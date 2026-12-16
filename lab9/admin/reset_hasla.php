<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
secure_session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');

function escReset(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$komunikat = '';
$blad = '';
$token = null;
$pokazFormularz = false;
$pokazFormularzProsby = false;
$tokenWazny = false;
$csrfReset = $_SESSION['csrf_reset'] ?? null;
$csrfAdmin = $_SESSION['csrf_admin'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['wyslano'] ?? null) === '1') {
    $komunikat = 'Jeśli adres należy do konta, sprawdź skrzynkę.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['token'])) {
    $pokazFormularzProsby = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && !array_key_exists('token', $_POST)) {
    $pokazFormularzProsby = true;

    if (!is_string($csrfAdmin) || $csrfAdmin === '') {
        $csrfAdmin = bin2hex(random_bytes(32));
        $_SESSION['csrf_admin'] = $csrfAdmin;
    }

    try {
        require_once __DIR__ . '/../contact.php';
        $pdo = require __DIR__ . '/cfg_auth.php';
        $wynikProsby = PrzypomnijHaslo($pdo);
        if (is_string($wynikProsby)) {
            $blad = $wynikProsby;
        }
    } catch (\Throwable $e) {
        error_log('Błąd prośby o reset hasła: ' . $e->getMessage());
        http_response_code(500);
        $blad = 'Wystąpił błąd serwera. Spróbuj ponownie później.';
    }
} elseif (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    $tokenRaw = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['token'] ?? null)
        : ($_GET['token'] ?? null);

    if (!is_string($tokenRaw) || preg_match('/\A[a-f0-9]{64}\z/', $tokenRaw) !== 1) {
        http_response_code(400);
        $blad = 'Link resetujący jest nieprawidłowy lub wygasł.';
    } else {
        $token = $tokenRaw;

        try {
            $pdo = require __DIR__ . '/cfg_auth.php';
            $tokenHash = hash('sha256', $token);

            // GET tylko pokazuje formularz. Skanery poczty często otwierają linki automatycznie.
            $sprawdz = $pdo->prepare(
                'SELECT 1 FROM admin_accounts '
                . 'WHERE reset_token_hash = :token_hash AND reset_expires_at > UTC_TIMESTAMP() LIMIT 1'
            );
            $sprawdz->execute(['token_hash' => $tokenHash]);

            $tokenWazny = $sprawdz->fetchColumn() !== false;
            if (!$tokenWazny) {
                http_response_code(400);
                $blad = 'Link resetujący jest nieprawidłowy lub wygasł.';
            } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $csrfPost = $_POST['csrf_reset'] ?? null;
                if (!is_string($csrfReset) || !is_string($csrfPost) || !hash_equals($csrfReset, $csrfPost)) {
                    http_response_code(403);
                    $blad = 'Nieprawidłowy token formularza. Odśwież stronę i spróbuj ponownie.';
                } else {
                    $haslo = $_POST['password'] ?? null;
                    $powtorzoneHaslo = $_POST['password_confirm'] ?? null;

                    if (!is_string($haslo) || preg_match('//u', $haslo) !== 1
                        || mb_strlen($haslo, 'UTF-8') < 12 || strlen($haslo) > 72) {
                        http_response_code(400);
                        $blad = 'Hasło musi mieć co najmniej 12 znaków i maksymalnie 72 bajty UTF-8.';
                    } elseif (!is_string($powtorzoneHaslo) || !hash_equals($haslo, $powtorzoneHaslo)) {
                        http_response_code(400);
                        $blad = 'Podane hasła nie są zgodne.';
                    } else {
                        $nowyHash = password_hash($haslo, PASSWORD_DEFAULT);
                        $aktualizuj = $pdo->prepare(
                            'UPDATE admin_accounts SET password_hash = :password_hash, '
                            . 'reset_token_hash = NULL, reset_expires_at = NULL, '
                            . 'session_version = session_version + 1 '
                            . 'WHERE reset_token_hash = :token_hash '
                            . 'AND reset_expires_at > UTC_TIMESTAMP()'
                        );
                        $aktualizuj->execute([
                            'password_hash' => $nowyHash,
                            'token_hash' => $tokenHash,
                        ]);

                        if ($aktualizuj->rowCount() === 1) {
                            session_regenerate_id(true);
                            unset($_SESSION['csrf_reset']);
                            header('Location: admin.php?zmieniono=1', true, 303);
                            exit;
                        }

                        $tokenWazny = false;
                        http_response_code(400);
                        $blad = 'Link resetujący jest nieprawidłowy lub wygasł.';
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('Błąd resetowania hasła: ' . $e->getMessage());
            http_response_code(500);
            $tokenWazny = false;
            $blad = 'Wystąpił błąd serwera. Spróbuj ponownie później.';
        }

        $pokazFormularz = $tokenWazny;
    }
} else {
    http_response_code(405);
    header('Allow: GET, POST');
    $blad = 'Nieobsługiwana metoda żądania.';
}

if (($_SERVER['REQUEST_METHOD'] === 'GET') && ($_GET['zmieniono'] ?? null) === '1') {
    $komunikat = 'Hasło zostało zmienione. Możesz zalogować się do panelu.';
}

if ($pokazFormularz && (!is_string($csrfReset) || $csrfReset === '')) {
    $csrfReset = bin2hex(random_bytes(32));
    $_SESSION['csrf_reset'] = $csrfReset;
}

if ($pokazFormularzProsby && (!is_string($csrfAdmin) || $csrfAdmin === '')) {
    $csrfAdmin = bin2hex(random_bytes(32));
    $_SESSION['csrf_admin'] = $csrfAdmin;
}
?>
<!doctype html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset hasła administratora</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <main>
        <h1>Reset hasła administratora</h1>
        <?php if ($komunikat !== ''): ?>
            <p role="status"><?= escReset($komunikat) ?></p>
        <?php endif; ?>
        <?php if ($blad !== ''): ?>
            <p role="alert"><?= escReset($blad) ?></p>
        <?php endif; ?>
        <?php if ($pokazFormularzProsby): ?>
            <form action="reset_hasla.php" method="post" class="admin-form reset-form">
                <input type="hidden" name="csrf_admin" value="<?= escReset((string) $csrfAdmin) ?>">
                <label for="reset_email">Adres e-mail administratora:</label>
                <input type="email" name="reset_email" id="reset_email" maxlength="254" required>
                <button type="submit">Wyślij link resetujący</button>
            </form>
        <?php endif; ?>
        <?php if ($pokazFormularz && $token !== null): ?>
            <form action="reset_hasla.php" method="post">
                <input type="hidden" name="token" value="<?= escReset($token) ?>">
                <input type="hidden" name="csrf_reset" value="<?= escReset((string) $csrfReset) ?>">
                <label for="password">Nowe hasło (co najmniej 12 znaków, maksymalnie 72 bajty UTF-8):</label>
                <input type="password" id="password" name="password" minlength="12" required>
                <label for="password_confirm">Powtórz nowe hasło:</label>
                <input type="password" id="password_confirm" name="password_confirm" minlength="12" maxlength="72" required>
                <button type="submit">Zmień hasło</button>
            </form>
        <?php endif; ?>
        <p><a href="admin.php">Przejdź do logowania administratora</a></p>
    </main>
</body>
</html>
