<?php
require __DIR__ . '/vendor/autoload.php';

// Load variables from .env (dotenv was not working :/ )
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($key, $val) = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);
            putenv("$key=$val");
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
}

use PHPMailer\PHPMailer\PHPMailer;

ini_set('display_errors', '0');       // Don't show errors in response
ini_set('log_errors', '1');           // Log errors instead
ini_set('html_errors', '0');          // Prevent HTML formatting of errors
error_reporting(E_ALL);               // Report all errors

$requestId = uniqid('req_', true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
    $data = [
        'obchodniJmeno' => $_POST['obchodniJmeno'] ?? '',
        'ico' => $_POST['ico'] ?? '',
        'icoId' => $_POST['icoId'] ?? '',
        'sidlo' => [
            'nazevStatu' => $_POST['nazevStatu'] ?? '',
            'textovaAdresa' => $_POST['textovaAdresa'] ?? ''
        ],
        'description' => $_POST['description'] ?? ''
    ];
    $email = $_POST['email'] ?? '';



// Save as JSON file in /json folder with name 'ico__timestamp.json'
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $ico = preg_replace('/[^A-Za-z0-9]/', '', $data['ico']);
    $timestamp = date('Ymd_His');
    $jsonDir = __DIR__ . '/json';
    if (!is_dir($jsonDir)) {
        mkdir($jsonDir, 0777, true);
    }
    $filename = $jsonDir . "/{$ico}__{$timestamp}.json";
    $jsonSaved = file_put_contents($filename, $json);
    if ($jsonSaved === false) {
        error_log("Failed to save JSON file: $filename");
    }

// Write to SQLite database 'db'
    $dbFile = 'db';
    $db = new SQLite3($dbFile);
    $db->exec('CREATE TABLE IF NOT EXISTS formdata (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        obchodniJmeno TEXT,
        ico TEXT,
        icoId TEXT,
        nazevStatu TEXT,
        textovaAdresa TEXT,
        description TEXT,
        created_at TEXT
    )');
    $sql = "INSERT INTO formdata (obchodniJmeno, ico, icoId, nazevStatu, textovaAdresa, description, created_at) VALUES (" .
        ($data['obchodniJmeno'] !== '' ? "'" . $db->escapeString($data['obchodniJmeno']) . "'" : "NULL") . ", " .
        ($data['ico'] !== '' ? "'" . $db->escapeString($data['ico']) . "'" : "NULL") . ", " .
        ($data['icoId'] !== '' ? "'" . $db->escapeString($data['icoId']) . "'" : "NULL") . ", " .
        ($data['sidlo']['nazevStatu'] !== '' ? "'" . $db->escapeString($data['sidlo']['nazevStatu']) . "'" : "NULL") . ", " .
        ($data['sidlo']['textovaAdresa'] !== '' ? "'" . $db->escapeString($data['sidlo']['textovaAdresa']) . "'" : "NULL") . ", " .
        ($data['description'] !== '' ? "'" . $db->escapeString($data['description']) . "'" : "NULL") . ", " .
        "'" . $db->escapeString(date('Y-m-d H:i:s')) . "'" .
    ")";
    $insertResult = $db->exec($sql);
    $db->close();

    // Default success message
    $response = [
        'status' => 'info',
        'message' => 'Data byla uložena.',
        'requestId' => $requestId
    ];

    // Handle database errors
    if ($insertResult === false) {
        $response['status'] = 'warning';
        $response['message'] = 'Chyba při ukládání do databáze: ' . $db->lastErrorMsg();
    }

    // Only attempt email if database succeeded
    if ($response['status'] == 'info') {
        if (isset($_POST['sendEmail']) && $_POST['sendEmail'] == '1' && !empty($email)) {
            $to = $email;
            $subject = 'Formulář od ' . $data['obchodniJmeno'];
            $message = "Byl odeslán nový formulář, viz příloha.\n\nPopis:\n" . $data['description'];
            $headers = "From: noreply@localhost.com";

            $mailError = '';
            try {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $mail->SMTPDebug = 0;
                $mail->CharSet = 'UTF-8';
                $mail->Host = getenv('SMTP_HOST') ?: 'sandbox.smtp.mailtrap.io';
                $mail->SMTPAuth = true;
                $mail->Username = getenv('SMTP_USERNAME');
                $mail->Password = getenv('SMTP_PASSWORD');
                $mail->Port = (int)(getenv('SMTP_PORT') ?: 2525);
                $mail->setFrom('noreply@localhost.com', '');
                $mail->addAddress($to);
                $mail->Subject = $subject;
                // Simple text body
                $mail->Body = $message;
                // Attach the JSON payload as a file (in-memory)
                $mail->addStringAttachment($json, basename($filename), 'base64', 'application/json');

                $success = $mail->send();
            } catch (\Throwable $e) {
                $success = false;
                $mailError = $e->getMessage();
                error_log('PHPMailer exception: ' . $mailError . "\n" . $e->getTraceAsString());
            }

            if ($success) {
                $response['message'] = 'Data byla uložena a odeslána emailem.';
            } else {
                $response['status'] = 'warning';
                $response['message'] = 'Data byla uložena, ale nepodařilo se odeslat e-mail.';
                if ($mailError !== '') {
                    // include short error in logs for debugging
                    error_log('Mail send error: ' . $mailError);
                }
            }
        }
        // If email not requested, keep default "Data byla uložena."
    }
        header('Content-Type: application/json');
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } catch (\Throwable $e) {
        error_log('Unhandled exception: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Server error',
            'detail' => $e->getMessage(),
            'requestId' => $requestId
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
} else {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'warning',
        'message' => 'Formulář nebyl odeslán. Method musí být POST.',
        'requestId' => $requestId
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
?>
