<?php

return [

    'title' => 'Membership card',
    'logo' => 'Organization logo',
    'photo' => 'Member photograph',
    'qr' => 'QR code to verify this card',
    'verify_at' => 'Verify at',
    'no_expiry' => 'No expiry date',
    'print' => 'Print / save as PDF',
    'download_pdf' => 'Download PDF',
    'pdf_not_available' => 'The PDF download is not available for cards with Hindi text. Use Print and choose "Save as PDF" in your browser.',
    'live_note' => 'Anyone who scans the QR code sees the current status of your membership.',

    'fields' => [
        'name' => 'Name',
        'membership_id' => 'Membership number',
        'designation' => 'Designation',
        'institution' => 'Institution',
        'status' => 'Status',
        'validity' => 'Valid until',
    ],

    'verify' => [
        'title' => 'Membership verification',
        'valid' => 'This membership is valid.',
        'not_valid' => 'This membership is not valid.',
        'validity_ended' => 'The validity of this membership card has ended.',
        'card_withdrawn' => 'This card is no longer valid.',
        'unknown' => 'This verification link is not valid.',
        'checked_at' => 'Checked on :time',
    ],

    'admin' => [
        'title' => 'Membership card',
        'none' => 'No active card.',
        'generated' => 'Generated on :date',
        'regenerate' => 'Generate a new card',
        'regenerate_confirm' => 'Generate a new card? The old QR code stops working.',
        'regenerated' => 'A new card was generated. The old QR code no longer verifies.',
        'revoke' => 'Revoke card',
        'revoke_confirm' => 'Revoke this card? Its QR code stops working.',
        'revoked' => 'Card revoked.',
        'reason' => 'Reason',
    ],

    'errors' => [
        'not_approved' => 'A card can be generated only for an approved member.',
        'no_card' => 'There is no active card.',
        'unavailable' => 'Your membership card is not available. It is issued after approval and only while your membership is valid.',
    ],

];
