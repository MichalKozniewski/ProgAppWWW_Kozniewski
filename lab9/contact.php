<?php

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends a plain-text message using the configured SMTP server.
 *
 * @param string      $odbiorca Recipient address.
 * @param string      $temat    Message subject.
 * @param string      $tresc    Plain-text message body.
 * @param string|null $replyTo  Optional Reply-To address.
 * @throws \PHPMailer\PHPMailer\Exception When PHPMailer cannot send the message.
 */
function WyslijSmtp(string $odbiorca, string $temat, string $tresc, ?string $replyTo = null): void
{
    $cfg = require __DIR__ . '/cfg_mail.php';

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = $cfg['smtp_host'];
    $mail->Port = $cfg['smtp_port'];
    $mail->SMTPAuth = false;
    $mail->SMTPAutoTLS = false;
    $mail->Timeout = 5;

    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->addAddress($odbiorca);

    if ($replyTo !== null && $replyTo !== '') {
        $mail->addReplyTo($replyTo);
    }

    $mail->isHTML(false);
    $mail->Subject = $temat;
    $mail->Body = $tresc;

    $mail->send();
}

/**
 * Processes a contact POST, returning form data and an error or redirecting after success.
 *
 * @return array{email: string, temat: string, tresc: string, komunikat: string}|null
 */
function WyslijMailKontakt(): ?array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return null;
    }

    secure_session_start();

    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_contact']) || !is_string($token) || !hash_equals($_SESSION['csrf_contact'], $token)) {
        http_response_code(403);
        return [
            'email' => '',
            'temat' => '',
            'tresc' => '',
            'komunikat' => 'Błąd weryfikacji formularza (CSRF). Odśwież stronę.'
        ];
    }

    if (isset($_SESSION['kontakt_last_sent']) && (time() - $_SESSION['kontakt_last_sent']) < 30) {
        http_response_code(429);
        return [
            'email' => '',
            'temat' => '',
            'tresc' => '',
            'komunikat' => 'Zbyt wiele prób. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.'
        ];
    }

    $dane = WalidujKontakt(
        $_POST['email'] ?? null,
        $_POST['temat'] ?? null,
        $_POST['tresc'] ?? null
    );

    if (!empty($dane['bledy'])) {
        http_response_code(400);
        return [
            'email' => $dane['email'],
            'temat' => $dane['temat'],
            'tresc' => $dane['tresc'],
            'komunikat' => implode(' ', $dane['bledy'])
        ];
    }

    $email = $dane['email'];
    $temat = $dane['temat'];
    $tresc = $dane['tresc'];

    try {
        $cfg = require __DIR__ . '/cfg_mail.php';
        $calaTresc = "Od: " . $email . "\n"
                   . "Temat klienta: " . $temat . "\n\n"
                   . $tresc;

        WyslijSmtp(
            $cfg['contact_to'],
            'Nowa wiadomość ze strony kontaktowej',
            $calaTresc,
            $email
        );
    } catch (\Throwable $e) {
        error_log('Błąd SMTP: ' . $e->getMessage());
        http_response_code(503);
        return [
            'email' => $email,
            'temat' => $temat,
            'tresc' => $tresc,
            'komunikat' => 'Błąd serwera pocztowego. Spróbuj ponownie później.'
        ];
    }

    $_SESSION['kontakt_last_sent'] = time();
    $_SESSION['kontakt_ok'] = true;
    header('Location: index.php?idp=kontakt', true, 303);
    exit;
}

/**
 * Validates and trims contact-form values without sending mail.
 *
 * @param mixed $email Sender address submitted by the form.
 * @param mixed $temat Contact subject submitted by the form.
 * @param mixed $tresc Contact message submitted by the form.
 * @return array{email: string, temat: string, tresc: string, bledy: list<string>}
 */
function WalidujKontakt(mixed $email, mixed $temat, mixed $tresc): array
{
    $bledy = [];

    if (!is_string($email) || !is_string($temat) || !is_string($tresc)) {
        return [
            'email' => '',
            'temat' => '',
            'tresc' => '',
            'bledy' => ['Nieprawidłowe dane w formularzu.']
        ];
    }

    $email = trim($email);
    $temat = trim($temat);
    $tresc = trim($tresc);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $bledy[] = 'Podaj poprawny adres e-mail.';
    }

    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        $bledy[] = 'Temat musi mieć od 3 do 120 znaków.';
    }

    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        $bledy[] = 'Treść musi mieć od 10 do 2000 znaków.';
    }

    return [
        'email' => $email,
        'temat' => $temat,
        'tresc' => $tresc,
        'bledy' => $bledy
    ];
}

function PrzypomnijHaslo(PDO $pdo): ?string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return null;
    }

    secure_session_start();

    $token = $_POST['csrf_admin'] ?? '';
    if (empty($_SESSION['csrf_admin']) || !is_string($token) || !hash_equals($_SESSION['csrf_admin'], $token)) {
        http_response_code(403);
        return 'Nieprawidłowy token CSRF.';
    }

    if (isset($_SESSION['reset_last_sent']) && (time() - $_SESSION['reset_last_sent']) < 30) {
        http_response_code(429);
        return 'Zbyt wiele prób. Odczekaj 30 sekund przed kolejną próbą resetu hasła.';
    }

    $email = $_POST['reset_email'] ?? null;
    $email = is_string($email) ? trim($email) : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        return 'Podaj poprawny adres e-mail.';
    }

    $_SESSION['reset_last_sent'] = time();

    try {
        $stmt = $pdo->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $admin = $stmt->fetch();

        if ($admin !== false) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $upd = $pdo->prepare(
                'UPDATE admin_accounts SET reset_token_hash = :token_hash, '
                . 'reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) '
                . 'WHERE id = :id'
            );
            $upd->execute([
                'token_hash' => $tokenHash,
                'id' => $admin['id'],
            ]);

            $cfgMail = require __DIR__ . '/cfg_mail.php';
            $linkResetu = rtrim($cfgMail['base_url'], '/') . '/admin/reset_hasla.php?token=' . rawurlencode($token);

            WyslijSmtp(
                $admin['email'],
                'TechPunkt – Reset hasła administratora',
                "Aby ustawić nowe hasło, otwórz link:\n" . $linkResetu
            );
        }
    } catch (\Throwable $e) {
        error_log('Błąd przypominania hasła: ' . $e->getMessage());
    }

    header('Location: reset_hasla.php?wyslano=1', true, 303);
    exit;
}

function PokazKontakt(?array $stan = null): string
{
    secure_session_start();

    if (empty($_SESSION['csrf_contact'])) {
        $_SESSION['csrf_contact'] = bin2hex(random_bytes(32));
    }

    $komunikat = '';
    $email = '';
    $temat = '';
    $tresc = '';

    if ($stan !== null) {
        $komunikat = $stan['komunikat'];
        $email = $stan['email'];
        $temat = $stan['temat'];
        $tresc = $stan['tresc'];
    } elseif (!empty($_SESSION['kontakt_ok'])) {
        unset($_SESSION['kontakt_ok']);
        $komunikat = 'Dziękujemy! Twoja wiadomość została wysłana.';
    }

    $html = '<section class="kontakt-sekcja">';
    $html .= '<h2>Kontakt</h2>';

    if ($komunikat !== '') {
        $html .= '<p class="kontakt-komunikat">' . htmlspecialchars($komunikat, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    $html .= '<form action="index.php?idp=kontakt" method="post" class="formularz-kontakt">';
    $html .= '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_contact'], ENT_QUOTES, 'UTF-8') . '">';

    $html .= '<div class="pole">';
    $html .= '<label for="email">Adres e-mail:</label>';
    $html .= '<input type="email" name="email" id="email" required value="' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '">';
    $html .= '</div>';

    $html .= '<div class="pole">';
    $html .= '<label for="temat">Temat (3–120 znaków):</label>';
    $html .= '<input type="text" name="temat" id="temat" required minlength="3" maxlength="120" value="' . htmlspecialchars($temat, ENT_QUOTES, 'UTF-8') . '">';
    $html .= '</div>';

    $html .= '<div class="pole">';
    $html .= '<label for="tresc">Treść wiadomości (10–2000 znaków):</label>';
    $html .= '<textarea name="tresc" id="tresc" required minlength="10" maxlength="2000">' . htmlspecialchars($tresc, ENT_QUOTES, 'UTF-8') . '</textarea>';
    $html .= '</div>';

    $html .= '<div class="pole"><button type="submit">Wyślij</button></div>';
    $html .= '</form>';
    $html .= '</section>';

    return $html;
}