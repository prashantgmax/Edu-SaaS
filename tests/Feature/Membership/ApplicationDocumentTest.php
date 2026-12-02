<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\User;
use App\Services\Admin\AssignmentService;
use App\Services\Membership\MembershipApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;
use Tests\Unit\Membership\MembershipRulesTest;

/**
 * Roadmap Phase 6: document upload, invalid file rejected, private document
 * access (owner + authorized verification roles only).
 */
class ApplicationDocumentTest extends TestCase
{
    use BuildsApplications, CreatesAdmins, RefreshDatabase;

    private User $user;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seedRbac();
        $this->createMasterOptions();
        $this->user = $this->applicant();
        $this->member = app(MembershipApplicationService::class)->start($this->user);
    }

    private function upload(string $type, UploadedFile $file): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user, 'web')->post("/member/application/documents/{$type}", ['document' => $file]);
    }

    public function test_photo_is_stored_privately_under_a_random_name_without_metadata(): void
    {
        $jpeg = MembershipRulesTest::jpegWithOrientation(6, 'II', 400, 300); // camera says "rotate 90°"
        $this->assertStringContainsString('Exif', $jpeg);

        $this->upload('profile_photo', UploadedFile::fake()->createWithContent('My Photo.JPG', $jpeg))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('membership.upload.saved'));

        $document = $this->member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO);
        $file = $document->fileUpload;

        $this->assertSame('private', $file->disk);
        $this->assertMatchesRegularExpression('#^profile_photo/\d{4}/\d{2}/[0-9a-f-]{36}\.jpg$#', $file->path);
        $this->assertStringNotContainsString('My Photo', $file->path);
        $this->assertSame('My Photo.jpg', $file->original_name);
        $this->assertSame('image/jpeg', $file->mime_type);
        $this->assertSame($this->user->id, $file->uploaded_by_user_id);
        Storage::disk('private')->assertExists($file->path);
        $this->assertFalse(Storage::disk('public')->exists($file->path));

        $stored = Storage::disk('private')->get($file->path);
        $this->assertStringNotContainsString('Exif', $stored);           // metadata stripped
        $this->assertSame(hash('sha256', $stored), $file->sha256);
        [$width, $height] = getimagesizefromstring($stored);
        $this->assertSame([300, 400], [$width, $height]);               // turned upright
        $this->assertSame(['width' => 300, 'height' => 400, 'reencoded' => true], $file->metadata);
    }

    public function test_identity_proof_accepts_pdf_and_images(): void
    {
        $this->upload('identity_proof', $this->identityPdf())->assertSessionHasNoErrors();
        $pdf = $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)->fileUpload;
        $this->assertSame('application/pdf', $pdf->mime_type);
        $this->assertStringEndsWith('.pdf', $pdf->path);

        $this->upload('identity_proof', UploadedFile::fake()->image('aadhaar-masked.png', 800, 500))->assertSessionHasNoErrors();
        $this->assertSame('image/png', $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)->fileUpload->mime_type);
    }

    public function test_replacing_a_document_keeps_the_previous_one_as_history(): void
    {
        $this->upload('profile_photo', $this->photo('first.jpg'));
        $this->upload('profile_photo', $this->photo('second.png'));

        $documents = MemberDocument::query()->where('member_id', $this->member->id)->orderBy('id')->get();
        $this->assertCount(2, $documents);
        $this->assertFalse($documents[0]->is_current);
        $this->assertTrue($documents[1]->is_current);
        $this->assertSame('second.png', $this->member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)->fileUpload->original_name);
    }

    public function test_invalid_files_are_rejected(): void
    {
        $cases = [
            'profile_photo' => [
                UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo "not an image";'),       // extension lies
                UploadedFile::fake()->createWithContent('photo.png', "GIF89a\x01\x00\x01\x00\x00\x00\x00;"), // wrong type inside
                UploadedFile::fake()->image('tiny.jpg', 50, 50),                                             // too small
                UploadedFile::fake()->image('photo.gif', 400, 400),                                          // type not allowed
                UploadedFile::fake()->createWithContent('photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
                UploadedFile::fake()->image('huge.jpg', 400, 400)->size(3000),                               // over 2048 KB
                $this->identityPdf('photo.pdf'),                                                              // PDF is not a photo
            ],
            'identity_proof' => [
                UploadedFile::fake()->createWithContent('id.pdf', 'plain text pretending to be a PDF'),
                UploadedFile::fake()->createWithContent('id.exe', "MZ\x90\x00binary"),
                UploadedFile::fake()->create('id.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
                $this->identityPdf()->size(6000),
            ],
        ];

        // Eleven uploads in a row would hit the upload rate limit (tested separately).
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        foreach ($cases as $type => $files) {
            foreach ($files as $index => $file) {
                $this->upload($type, $file);
                // Rejected either by the form request or — when the content
                // contradicts the name — by the content sniffing in PrivateFileStore.
                // (Laravel's fake uploads report a MIME type from the file name.)
                $errors = session('errors');
                $this->assertTrue(
                    $errors !== null && ($errors->has('document') || $errors->has('document_'.$type)),
                    "{$type} case {$index} ({$file->getClientOriginalName()}) was accepted",
                );
            }
        }

        $this->assertSame(0, MemberDocument::query()->count());
        $this->assertSame(0, FileUpload::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_uploads_are_rate_limited_per_account(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->upload('identity_proof', $this->identityPdf())->assertRedirect();
        }

        $this->upload('identity_proof', $this->identityPdf())->assertStatus(429);
        $this->assertSame(10, MemberDocument::query()->count());
    }

    public function test_unknown_document_types_are_not_routes(): void
    {
        $this->upload('signature', $this->photo())->assertNotFound();
    }

    public function test_owner_can_view_their_own_documents_with_safe_headers(): void
    {
        $this->upload('profile_photo', $this->photo());
        $this->upload('identity_proof', $this->identityPdf());
        $photo = $this->member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO);
        $identity = $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);

        $response = $this->get("/member/application/documents/{$photo->id}/file")->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));

        // PDFs are never rendered inline in the application's origin.
        $pdf = $this->get("/member/application/documents/{$identity->id}/file")->assertOk();
        $this->assertStringStartsWith('attachment', (string) $pdf->headers->get('Content-Disposition'));
    }

    public function test_other_members_and_guests_cannot_reach_a_document(): void
    {
        $this->upload('identity_proof', $this->identityPdf());
        $document = $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);

        $other = $this->applicant();
        app(MembershipApplicationService::class)->start($other);
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web')->get("/member/application/documents/{$document->id}/file")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->get("/member/application/documents/{$document->id}/file")->assertRedirect(route('login'));
    }

    public function test_verifiers_reach_documents_only_through_the_admin_panel_and_are_audited(): void
    {
        $this->upload('identity_proof', $this->identityPdf());
        $document = $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF);
        $url = "/admin/members/{$this->member->id}/documents/{$document->id}";

        $superAdmin = $this->superAdmin();
        $assigned = $this->verificationOfficer();
        $unassigned = $this->verificationOfficer();
        $electionOfficer = $this->electionOfficer();
        $this->member->forceFill(['status' => MembershipStatus::Submitted])->save(); // drafts are private (Phase 8)
        app(AssignmentService::class)->assignVerificationTask($this->member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $assigned, $superAdmin);

        $this->app['auth']->forgetGuards();
        $this->actingAs($superAdmin, 'admin')->get($url)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($assigned, 'admin')->get($url)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($unassigned, 'admin')->get($url)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($electionOfficer, 'admin')->get($url)->assertForbidden();

        // A document id that belongs to someone else is not served through this member.
        $otherMember = app(MembershipApplicationService::class)->start($this->applicant());
        $otherMember->forceFill(['status' => MembershipStatus::Submitted])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($superAdmin, 'admin')->get("/admin/members/{$otherMember->id}/documents/{$document->id}")->assertNotFound();

        $views = AdminActivityLog::query()->where('action', 'member.document_viewed')->get();
        $this->assertSame([$superAdmin->id, $assigned->id], $views->pluck('actor_user_id')->all());
        $this->assertSame('identity_proof', $views->first()->new_value['document_type']);

        // A member session cannot use the admin route.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user, 'web')->get($url)->assertRedirect(route('admin.login'));
    }

    public function test_no_public_url_exists_for_private_files(): void
    {
        $this->upload('identity_proof', $this->identityPdf());
        $file = $this->member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)->fileUpload;

        $this->app['auth']->forgetGuards();
        $this->get('/storage/'.$file->path)->assertNotFound();
        $this->get('/'.$file->path)->assertNotFound();
        $this->assertArrayNotHasKey('path', $file->toArray());
    }
}
