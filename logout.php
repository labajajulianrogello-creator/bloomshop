<?php
// FILE LOCATION: bloomshop/logout.php
require_once __DIR__ . '/includes/auth.php';

// Only a POST with a valid CSRF token can log you out (the Logout button in the header sends one)
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    redirect('/index.php');
}
logout_user();
session_start();                         // new session just to carry the flash message
flash('success', 'You have been logged out.');
redirect('/login.php');
