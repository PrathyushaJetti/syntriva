<?php
// subscribe.php - Newsletter subscription backend for Syntriva

header('Content-Type: application/json');

// 1. Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

// 2. Get and validate email
$email = trim($_POST['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'invalid', 'message' => 'Please enter a valid email address.']);
    exit;
}

// 3. Send to Google Sheet via Apps Script webhook
// Reuse the existing newsletter Apps Script endpoint already used in the project.
// This endpoint expects application/x-www-form-urlencoded data and returns JSON.
$sheetWebhookUrl = 'https://script.google.com/macros/s/AKfycbx0pcq93024iQsE7_3WTxP6ovzOLoLkkFg2GAyXg-SHerPeaOtTIyJoB21qY-I4kDhNFg/exec';

$postData = http_build_query([
    'email' => $email,
]);

$ch = curl_init($sheetWebhookUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // follow 302 redirects from Apps Script
$userAgent = 'SyntrivaNewsletterBot/1.0 (+https://www.syntriva.in)';
curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
$response = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

if ($response === false) {
    $curlErr = curl_error($ch);
    curl_close($ch);
    echo json_encode(['status' => 'error', 'message' => 'Unable to connect to subscription service.' . ($curlErr ? " ($curlErr)" : '')]);
    exit;
}

curl_close($ch);

// Treat 2xx and 3xx (after following redirects) as OK
if ($httpCode < 200 || $httpCode >= 400) {
    echo json_encode(['status' => 'error', 'message' => "Subscription service returned HTTP {$httpCode}."]);
    exit;
}

$trimmed = trim($response);
$sheetResult = null;

// Try JSON first
if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
    $decoded = json_decode($response, true);
    if (is_array($decoded)) {
        $sheetResult = $decoded;
    }
}

// If not JSON, accept common plain-text responses from Apps Script
if (!is_array($sheetResult)) {
    $lower = strtolower($trimmed);

    // Some Apps Scripts return HTML — treat as error
    if (str_starts_with($lower, '<!doctype') || str_starts_with($lower, '<html')) {
        echo json_encode(['status' => 'error', 'message' => 'Subscription service returned an HTML page (not JSON). Check Apps Script deployment access.']);
        exit;
    }

    if (str_contains($lower, 'duplicate') || str_contains($lower, 'already')) {
        $sheetResult = ['status' => 'duplicate', 'message' => 'You have already subscribed with this email.'];
    } elseif (str_contains($lower, 'success') || str_contains($lower, 'subscribed') || str_contains($lower, 'ok')) {
        $sheetResult = ['status' => 'success', 'message' => 'Subscribed successfully.'];
    }
}

// Expect JSON like: { "status": "success", "message": "..."} or { "status": "duplicate", "message": "..." }
if (!is_array($sheetResult) || !isset($sheetResult['status'])) {
    $snippet = mb_substr($trimmed, 0, 180);
    echo json_encode(['status' => 'error', 'message' => 'Unexpected response from subscription service.' . ($snippet ? " Response: {$snippet}" : '')]);
    exit;
}

// Handle duplicate subscription
if ($sheetResult['status'] === 'duplicate') {
    echo json_encode([
        'status' => 'duplicate',
        'message' => $sheetResult['message'] ?? 'You have already subscribed with this email.',
    ]);
    exit;
}

// If Google Sheet reported an error, surface it
if ($sheetResult['status'] !== 'success') {
    echo json_encode([
        'status' => 'error',
        'message' => $sheetResult['message'] ?? 'Subscription failed. Please try again later.',
    ]);
    exit;
}

// 4. Send confirmation emails (admin + subscriber)
$adminEmail = 'connect@syntriva.in';
$fromEmail  = 'connect@syntriva.in'; // must be a valid domain email for your server

$headers  = "From: {$fromEmail}\r\n";
$headers .= "Reply-To: {$fromEmail}\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";

// Admin notification email
$adminSubject = 'New Newsletter Subscription';
$adminBody    = "
    <h2>New Newsletter Subscription</h2>
    <p><strong>Email:</strong> {$email}</p>
";

// Subscriber confirmation email
$userSubject = 'Thank you for subscribing!';
$userBody    = "
    <h2>Welcome to Syntriva!</h2>
    <p>Thank you for subscribing to our AI-driven community newsletter.</p>
    <p>You will now receive updates, insights, and news from Syntriva.</p>
";

$adminSent = @mail($adminEmail, $adminSubject, $adminBody, $headers);
$userSent  = @mail($email, $userSubject, $userBody, $headers);

// 5. Final response back to the frontend
if ($adminSent && $userSent) {
    echo json_encode([
        'status'  => 'success',
        'message' => $sheetResult['message'] ?? 'Thank you for subscribing!',
    ]);
} else {
    // Even if email fails, subscription is saved in Google Sheet
    echo json_encode([
        'status'  => 'success',
        'message' => ($sheetResult['message'] ?? 'You are subscribed.') . ' (Email delivery may have failed.)',
    ]);
}

