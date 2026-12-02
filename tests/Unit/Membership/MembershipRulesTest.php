<?php

namespace Tests\Unit\Membership;

use App\Enums\MembershipStatus;
use App\Rules\PersonName;
use App\Services\Membership\MembershipStatusMachine;
use App\Support\Images\JpegOrientation;
use App\Support\RegistrationReference;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Status transitions (proposed map), Registration Reference, person names,
 * JPEG orientation reading.
 */
class MembershipRulesTest extends TestCase
{
    public function test_only_the_seven_srs_statuses_exist(): void
    {
        $this->assertSame(
            ['draft', 'submitted', 'pending_verification', 'approved', 'rejected', 'suspended', 'expired'],
            array_map(fn ($s) => $s->value, MembershipStatus::cases()),
        );
    }

    public function test_transition_map_follows_the_proposed_roadmap(): void
    {
        $allowed = fn (MembershipStatus $from) => array_map(fn ($s) => $s->value, MembershipStatusMachine::allowedFrom($from));

        $this->assertSame(['submitted'], $allowed(MembershipStatus::Draft));
        $this->assertSame(['pending_verification'], $allowed(MembershipStatus::Submitted));
        $this->assertSame(['approved', 'rejected'], $allowed(MembershipStatus::PendingVerification));
        $this->assertSame(['suspended', 'expired'], $allowed(MembershipStatus::Approved));
        $this->assertSame(['approved'], $allowed(MembershipStatus::Suspended));
        $this->assertSame(['approved'], $allowed(MembershipStatus::Expired));
        $this->assertSame([], $allowed(MembershipStatus::Rejected)); // BD-06 undecided

        $this->assertFalse(MembershipStatusMachine::canMove(MembershipStatus::Draft, MembershipStatus::Approved));
        $this->assertFalse(MembershipStatusMachine::canMove(MembershipStatus::Submitted, MembershipStatus::Draft));
    }

    public function test_registration_reference_is_random_and_well_formed(): void
    {
        $references = [];
        for ($i = 0; $i < 2000; $i++) {
            $reference = RegistrationReference::generate();
            $this->assertMatchesRegularExpression(RegistrationReference::pattern(), $reference);
            $this->assertDoesNotMatchRegularExpression('/[ILOU]/', substr($reference, 4));
            $references[] = $reference;
        }

        $this->assertCount(2000, array_unique($references));
        $this->assertMatchesRegularExpression('/^REG-[0-9A-Z]{10}$/', $references[0]);

        config(['eams.registration.reference_prefix' => 'TST']);
        $this->assertStringStartsWith('TST-', RegistrationReference::generate());
    }

    public function test_person_names(): void
    {
        $valid = ['Asha Verma', 'O\'Neil', 'R. K. Sharma', 'Anne-Marie', 'आशा वर्मा', 'क्षत्रिय'];
        $invalid = ['', ' Asha', '1Asha', 'Asha1', '=Asha', 'Asha<script>', "Asha\nVerma", '.Asha'];

        foreach ($valid as $name) {
            $this->assertTrue(Validator::make(['n' => $name], ['n' => [new PersonName]])->passes(), $name);
        }
        foreach ($invalid as $name) {
            $this->assertFalse(Validator::make(['n' => $name], ['n' => ['required', new PersonName]])->passes(), var_export($name, true));
        }
    }

    public function test_jpeg_orientation_is_read_without_the_exif_extension(): void
    {
        foreach (['II' => 6, 'MM' => 8] as $order => $orientation) {
            $path = tempnam(sys_get_temp_dir(), 'jpg');
            file_put_contents($path, self::jpegWithOrientation($orientation, $order));
            $this->assertSame($orientation, JpegOrientation::read($path));
            @unlink($path);
        }

        $plain = tempnam(sys_get_temp_dir(), 'jpg');
        $image = imagecreatetruecolor(10, 10);
        imagejpeg($image, $plain);
        $this->assertSame(1, JpegOrientation::read($plain));
        file_put_contents($plain, 'not a jpeg');
        $this->assertSame(1, JpegOrientation::read($plain));
        @unlink($plain);
    }

    /**
     * A real JPEG with an APP1 Exif segment carrying only the Orientation tag.
     */
    public static function jpegWithOrientation(int $orientation, string $order = 'II', int $width = 40, int $height = 20): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $s = $order === 'II' ? 'v' : 'n';
        $l = $order === 'II' ? 'V' : 'N';
        $tiff = $order.pack($s, 42).pack($l, 8)
            .pack($s, 1)                                   // one IFD entry
            .pack($s, 0x0112).pack($s, 3).pack($l, 1)      // Orientation, SHORT, count 1
            .pack($s, $orientation).pack($s, 0)            // value (padded)
            .pack($l, 0);                                  // no next IFD
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }
}
