<?php

namespace App\Support;

use App\Models;

/**
 * Keys stored in polymorphic *_type columns (payable_type, subject_type,
 * notifiable_type, tokenable_type). Changing a key requires a data migration.
 * BallotRecord is deliberately absent: nothing may point at a ballot.
 */
final class MorphMap
{
    public const MAP = [
        'user' => Models\User::class,
        'role' => Models\Role::class,
        'member' => Models\Member::class,
        'member_membership' => Models\MemberMembership::class,
        'member_document' => Models\MemberDocument::class,
        'membership_card' => Models\MembershipCard::class,
        'membership_plan' => Models\MembershipPlan::class,
        'master_option' => Models\MasterOption::class,
        'location' => Models\Location::class,
        'file_upload' => Models\FileUpload::class,
        'payment_transaction' => Models\PaymentTransaction::class,
        'payment_refund' => Models\PaymentRefund::class,
        'election' => Models\Election::class,
        'election_position' => Models\ElectionPosition::class,
        'election_rule' => Models\ElectionRule::class,
        'position' => Models\Position::class,
        'nomination' => Models\Nomination::class,
        'candidate' => Models\Candidate::class,
        'voter_list_version' => Models\VoterListVersion::class,
        'ballot_option' => Models\BallotOption::class,
        'election_result' => Models\ElectionResult::class,
        'admin_assignment' => Models\AdminAssignment::class,
        'approval_request' => Models\ApprovalRequest::class,
        'notification_template' => Models\NotificationTemplate::class,
        'support_ticket' => Models\SupportTicket::class,
        'website_setting' => Models\WebsiteSetting::class,
        'website_page' => Models\WebsitePage::class,
        'notice' => Models\Notice::class,
        'gallery_album' => Models\GalleryAlbum::class,
        'leadership_profile' => Models\LeadershipProfile::class,
    ];
}
