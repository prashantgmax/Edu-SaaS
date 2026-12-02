<?php

return [

    // Laravel defaults (generic on purpose — no account enumeration).
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'account_unavailable' => 'Your session has ended. Please sign in again.',

    'register' => [
        'title' => 'Create account',
        'heading' => 'Create your account',
        'intro' => 'Step 1 of 2. After your mobile number is verified you can fill in the membership application.',
        'name' => 'Full name',
        'mobile' => 'Mobile number',
        'mobile_help' => '10-digit mobile number. The one-time password (OTP) is sent on WhatsApp, or by email.',
        'email' => 'Email address',
        'password' => 'Password',
        'password_help' => 'At least 10 characters, with letters and numbers.',
        'password_confirmation' => 'Confirm password',
        'accept_terms' => 'I accept the Terms & Conditions and the Privacy Policy.',
        'whatsapp_opt_in' => 'Send me the OTP and association messages on WhatsApp.',
        'whatsapp_opt_in_help' => 'Optional. Without it, OTPs and messages are sent by email.',
        'submit' => 'Send OTP',
        'have_account' => 'Already have an account?',
        'unavailable' => 'This mobile number or email cannot be used for a new account.',
        'mobile_invalid' => 'Please enter a valid mobile number.',
        'verify_title' => 'Verify mobile number',
        'verify_heading' => 'Enter the OTP',
        'verify_intro' => 'Step 2 of 2. Enter the 6-digit code sent to :destination.',
        'verify_submit' => 'Verify and create account',
        'session_expired' => 'Your registration has expired. Please start again.',
        'completed' => 'Your account has been created.',
    ],

    'login' => [
        'title' => 'Member login',
        'heading' => 'Member login',
        'identifier' => 'Mobile number or email',
        'password' => 'Password',
        'remember' => 'Keep me signed in on this device',
        'submit' => 'Log in',
        'forgot' => 'Forgot password?',
        'no_account' => 'New member?',
        'create_account' => 'Create an account',
        'logged_out' => 'You have been signed out.',
    ],

    'passwords' => [
        'forgot_title' => 'Forgot password',
        'forgot_heading' => 'Reset your password',
        'forgot_intro' => 'Enter your registered mobile number or email. If an account exists, we will send a one-time password.',
        'forgot_submit' => 'Send OTP',
        'sent_generic' => 'If an account exists for these details, a one-time password has been sent.',
        'reset_title' => 'Set a new password',
        'reset_heading' => 'Set a new password',
        'reset_intro' => 'Enter the one-time password you received and choose a new password.',
        'new_password' => 'New password',
        'new_password_confirmation' => 'Confirm new password',
        'reset_submit' => 'Save new password',
        'reset_done' => 'Your password has been changed. You have been signed out everywhere; please log in again.',
        'back_to_login' => 'Back to login',
    ],

    'otp' => [
        'code' => 'One-time password (OTP)',
        'code_help' => '6 digits. Do not share it with anyone.',
        'resend' => 'Send a new OTP',
    ],

    'admin' => [
        'login_title' => 'Admin login',
        'login_heading' => 'Administration',
        'login_intro' => 'For authorized administrators only. A one-time password is required after your password.',
        'mfa_title' => 'Verify sign-in',
        'mfa_heading' => 'Two-step verification',
        'mfa_intro' => 'Enter the 6-digit code sent to :destination.',
        'mfa_intro_generic' => 'Enter the 6-digit code we sent you.',
        'mfa_submit' => 'Verify',
        'mfa_expired' => 'Your sign-in attempt has expired. Please log in again.',
        'cancel' => 'Cancel',
    ],

    'member_dashboard' => [
        'welcome' => 'Welcome, :name',
        'mobile_unverified' => 'Your mobile number is not yet verified.',
    ],

    'admin_dashboard' => [
        'title' => 'Admin dashboard',
        'welcome' => 'Welcome, :name',
        'role' => 'Role: :role',
        'coming_soon' => 'Administration modules are added phase by phase.',
    ],

];
