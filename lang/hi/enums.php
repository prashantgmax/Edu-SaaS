<?php

return [

    'membership_status' => [
        'draft' => 'ड्राफ्ट',
        'submitted' => 'जमा किया गया',
        'pending_verification' => 'सत्यापन लंबित',
        'approved' => 'स्वीकृत',
        'rejected' => 'अस्वीकृत',
        'suspended' => 'निलंबित',
        'expired' => 'अवधि समाप्त',
    ],

    'nomination_status' => [
        'submitted' => 'जमा किया गया',
        'payment_pending' => 'भुगतान लंबित',
        'under_review' => 'समीक्षाधीन',
        'approved' => 'स्वीकृत',
        'rejected' => 'अस्वीकृत',
        'withdrawn' => 'वापस लिया गया',
    ],

    'election_status' => [
        'draft' => 'ड्राफ्ट',
        'published' => 'प्रकाशित',
        'nomination_open' => 'नामांकन खुला',
        'nomination_closed' => 'नामांकन बंद',
        'scrutiny' => 'संवीक्षा',
        'withdrawal_period' => 'नाम वापसी अवधि',
        'final_candidates_published' => 'अंतिम प्रत्याशी सूची प्रकाशित',
        'voting_open' => 'मतदान जारी',
        'voting_closed' => 'मतदान बंद',
        'counting' => 'मतगणना',
        'result_pending_approval' => 'परिणाम अनुमोदन लंबित',
        'result_published' => 'परिणाम प्रकाशित',
        'archived' => 'संग्रहीत',
    ],

    'payment_status' => [
        'created' => 'बनाया गया',
        'pending' => 'लंबित',
        'paid' => 'भुगतान सफल',
        'failed' => 'विफल',
        'expired' => 'समय-सीमा समाप्त',
        'refunded' => 'धनवापसी की गई',
        'partially_refunded' => 'आंशिक धनवापसी',
    ],

    'ticket_status' => [
        'open' => 'खुला',
        'in_progress' => 'प्रगति में',
        'resolved' => 'हल किया गया',
        'closed' => 'बंद',
    ],

    'notification_channel' => [
        'email' => 'ईमेल',
        'whatsapp' => 'व्हाट्सऐप',
        'website' => 'वेबसाइट',
    ],

];
