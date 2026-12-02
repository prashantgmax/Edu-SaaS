<?php

return [

    'sent' => 'A one-time password has been sent by :channel to :destination.',

    'channel' => [
        'whatsapp' => 'WhatsApp',
        'email' => 'email',
        'fake' => 'test channel',
    ],

    'purpose' => [
        'registration' => 'verify your mobile number and create your account',
        'login' => 'sign in',
        'password_reset' => 'reset your password',
        'voting_step_up' => 'confirm your identity before voting',
        'admin_mfa' => 'complete your administrator sign-in',
    ],

    'errors' => [
        'cooldown' => 'Please wait :seconds seconds before requesting a new code.',
        'daily_limit' => 'Too many codes have been requested. Please try again later.',
        'delivery_failed' => 'We could not send the code right now. Please try again later.',
        'invalid' => 'The code is incorrect or has expired.',
        'too_many_attempts' => 'Too many incorrect attempts. Please request a new code.',
    ],

    'mail' => [
        'subject' => 'Your one-time password — :organization',
        'greeting' => 'Hello,',
        'intro' => 'Use this one-time password to :purpose:',
        'expiry' => 'It expires in :minutes minutes and can be used only once.',
        'warning' => 'Never share this code with anyone. The association will never ask you for it.',
    ],

];
