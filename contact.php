<?php
// ================================
//  CONTACT FORM BACKEND (PHP)
// ================================

header('Content-Type: application/json; charset=utf-8');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit;
}

// =============================================
//  1. Collect and clean input
// =============================================
$name    = trim($_POST['name']    ?? '');
$email   = trim($_POST['email']   ?? '');
$phone   = trim($_POST['phone']   ?? '');
$subject = trim($_POST['subject'] ?? '');
$message = trim($_POST['message'] ?? '');

// =============================================
//  2. Basic server-side validation
// =============================================
$errors = [];

if (empty($name) || strlen($name) < 3 || !preg_match('/^[A-Za-z\s]+$/', $name)) {
    $errors[] = "Please enter a valid name (letters only, min 3 characters)";
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid email address";
}

if (empty($phone) || !preg_match('/^[6-9]\d{9}$/', $phone)) {
    $errors[] = "Please enter a valid 10-digit Indian mobile number";
}

if (empty($subject) || strlen($subject) < 3) {
    $errors[] = "Subject is too short (min 3 characters)";
}

if (empty($message) || strlen($message) < 10) {
    $errors[] = "Message is too short (min 10 characters)";
}

// Very basic spam check (you can make it stronger)
if (strlen($message) > 1500 || substr_count($message, 'http') > 3) {
    $errors[] = "Message looks suspicious";
}

// =============================================
//  If there are errors → return them
// =============================================
if (!empty($errors)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Validation failed',
        'errors'  => $errors
    ]);
    exit;
}

// =============================================
//  3. Prepare email
// =============================================
$to      = "connect@syntriva.in";           // ← CHANGE THIS
$from    = "connect@syntriva.in";     // should match your domain (or use your hosting email)
$subject = "[Contact Form] " . $subject;

$body = "New message from website:\n\n";
$body .= "Name:    $name\n";
$body .= "Email:   $email\n";
$body .= "Phone:   $phone\n";
$body .= "Subject: $subject\n";
$body .= "───────────────────────────────\n\n";
$body .= $message . "\n\n";
$body .= "Sent from: " . $_SERVER['HTTP_REFERER'] ?? 'direct' . "\n";
$body .= "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n";

$headers  = "From: $name <$email>\r\n";
$headers .= "Reply-To: $email\r\n";
$headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

// =============================================
//  4. Send email & respond
// =============================================
if (mail($to, $subject, $body, $headers)) {
    echo json_encode([
        'success' => true,
        'message' => 'Thank you! Your message has been sent.'
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Sorry, failed to send message. Please try again later.'
    ]);
}

exit;