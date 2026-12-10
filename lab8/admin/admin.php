<?php
require_once __DIR__ . '/../includes/session.php';
secure_session_start();

if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

$pdo = null;
$pdoAuth = null;
$blad_logowania = '';
$blad_zapisu = '';
$http_status = 200;
$nowaStrona = ['page_title' => '', 'alias' => '', 'page_content' => '', 'status' => false];
$strona = null;
$stronyHtml = '';
$widokHtml = '';
$zalogowany = false;

function esc(string $wartosc): string
{
    return htmlspecialchars($wartosc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dlugoscUtf8(string $wartosc): ?int
{
    if (preg_match('//u', $wartosc) !== 1) {
        return null;
    }
    $dlugosc = preg_match_all('/./us', $wartosc, $znaki);
    return $dlugosc === false ? null : $dlugosc;
}

function wymagajLogowania(): bool
{
    global $pdoAuth;

    if (($_SESSION['admin_zalogowany'] ?? null) !== true
        || !isset($_SESSION['admin_id'], $_SESSION['admin_session_version'])
        || !is_int($_SESSION['admin_id']) || !is_int($_SESSION['admin_session_version'])) {
        unset($_SESSION['admin_zalogowany'], $_SESSION['admin_id'], $_SESSION['admin_session_version']);
        return false;
    }

    $stmt = $pdoAuth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $sessionVersion = $stmt->fetchColumn();

    if ($sessionVersion === false || (int) $sessionVersion !== $_SESSION['admin_session_version']) {
        unset($_SESSION['admin_zalogowany'], $_SESSION['admin_id'], $_SESSION['admin_session_version']);
        return false;
    }

    return true;
}

function odczytajId($wartosc)
{
    if (!is_string($wartosc) || preg_match('/\A[1-9][0-9]*\z/', $wartosc) !== 1) {
        return false;
    }
    $id = filter_var($wartosc, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : false;
}

function pobierzPodstrone(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id'
    );
    $stmt->execute(['id' => $id]);
    $strona = $stmt->fetch();
    return $strona ?: null;
}

function FormularzLogowania(string $komunikatBledu = '', string $komunikatSukcesu = ''): string
{
    $bladHtml = $komunikatBledu === ''
        ? ''
        : '<p class="blad" role="alert">' . esc($komunikatBledu) . '</p>';

    $sukcesHtml = $komunikatSukcesu === ''
        ? ''
        : '<p role="status">' . esc($komunikatSukcesu) . '</p>';

    return '<form action="admin.php" method="post" class="admin-form login-form">'
        . '<h1>Panel administratora</h1>'
        . $bladHtml
        . $sukcesHtml
        . '<input type="hidden" name="akcja" value="zaloguj">'
        . '<input type="hidden" name="csrf_admin" value="' . esc($_SESSION['csrf_admin']) . '">'
        . '<label for="username">Login:</label>'
        . '<input type="text" name="username" id="username" maxlength="100" required>'
        . '<label for="password">Hasło:</label>'
        . '<input type="password" name="password" id="password" required>'
        . '<button type="submit">Zaloguj</button>'
        . '</form>'
        . '<p><a href="reset_hasla.php">Nie pamiętam hasła</a></p>';
}
function FormularzPodstrony(array $strona, string $akcja, bool $nowa = false): string
{
    $html = '<form action="admin.php" method="post" class="admin-form edit-form">'
        . '<input type="hidden" name="akcja" value="' . esc($akcja) . '">'
        . '<input type="hidden" name="csrf_admin" value="' . esc($_SESSION['csrf_admin']) . '">';

    if (!$nowa) {
        $html .= '<input type="hidden" name="id" value="' . esc((string) $strona['id']) . '">';
    }

    $html .= '<label for="page_title">Tytuł strony:</label>'
        . '<input type="text" name="page_title" id="page_title" maxlength="255" value="'
        . esc((string) $strona['page_title']) . '" required>';

    if ($nowa) {
        $html .= '<label for="alias">Alias strony:</label>'
            . '<input type="text" name="alias" id="alias" maxlength="20" pattern="[a-z0-9-]{1,20}" value="'
            . esc((string) $strona['alias']) . '" required>';
    } else {
        $html .= '<p><strong>Alias strony:</strong> ' . esc((string) $strona['alias']) . '</p>';
    }

    $html .= '<label for="page_content">Treść strony:</label>'
        . '<textarea name="page_content" id="page_content" rows="12" required>'
        . esc((string) $strona['page_content']) . '</textarea>'
        . '<label class="checkbox-label" for="status">'
        . '<input type="checkbox" name="status" id="status" value="1"'
        . (!empty($strona['status']) ? ' checked' : '') . '> Publikuj</label>'
        . '<button type="submit">' . ($nowa ? 'Dodaj stronę' : 'Zapisz zmiany') . '</button>'
        . '</form>';

    return $html;
}

function OczyscHtml(string $tresc): string
{
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Core.Encoding', 'UTF-8');
    $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
    $config->set('Attr.EnableID', true);
    $config->set('Attr.AllowedFrameTargets', ['_blank' => true]);
    $config->set('Attr.AllowedRel', ['noopener' => true, 'noreferrer' => true]);
    $config->set('HTML.SafeIframe', true);
    $config->set('URI.SafeIframeRegexp', '%\Ahttps://www\.youtube\.com/embed/[A-Za-z0-9_-]+\z%');
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
    $config->set(
        'HTML.Allowed',
        'section[id|class],article[id|class],div[id|class|role|aria-live],button[type|id|class|aria-pressed],'
        . 'h1[id|class],h2[id|class],h3[id|class],img[src|alt|width|height|id|class],'
        . 'p[id|class],a[href|target|rel|id|class],form[action|method|id|class],label[for|id|class],'
        . 'input[type|name|id|value|required|min|max|step|placeholder|minlength|maxlength|aria-describedby],'
        . 'select[name|id|required|class],option[value|selected],'
        . 'textarea[name|id|required|minlength|maxlength|aria-describedby],'
        . 'ul[id|class],li[id|class],table[id|class],caption,thead,tbody,tr,th[scope],td,strong,em,br,'
        . 'iframe[src|title|width|height|class|allow|referrerpolicy|allowfullscreen|frameborder|loading]'
    );
    $config->set('HTML.DefinitionID', 'lab7-page-content');
    $config->set('HTML.DefinitionRev', 2);

    $definition = $config->getHTMLDefinition(true);
    $definition->addElement('section', 'Block', 'Flow', 'Common');
    $definition->addElement('article', 'Block', 'Flow', 'Common');
    $definition->addAttribute('div', 'role', 'Text');
    $definition->addAttribute('div', 'aria-live', 'Enum#off,polite,assertive');
    $definition->addAttribute('button', 'aria-pressed', 'Text');
    $definition->addAttribute('textarea', 'aria-describedby', 'Text');
    $definition->addAttribute('input', 'aria-describedby', 'Text');
    $definition->addAttribute(
        'input',
        'type',
        'Enum#text,password,checkbox,button,radio,submit,reset,file,hidden,image,email,number'
    );
    $definition->addAttribute('input', 'required', 'Bool');
    $definition->addAttribute('input', 'min', 'Number');
    $definition->addAttribute('input', 'max', 'Number');
    $definition->addAttribute('input', 'step', 'Number');
    $definition->addAttribute('input', 'placeholder', 'Text');
    $definition->addAttribute('input', 'minlength', 'Number');
    $definition->addAttribute('input', 'maxlength', 'Number');
    $definition->addAttribute('select', 'required', 'Bool');
    $definition->addAttribute('textarea', 'required', 'Bool');
    $definition->addAttribute('textarea', 'placeholder', 'Text');
    $definition->addAttribute('textarea', 'minlength', 'Number');
    $definition->addAttribute('textarea', 'maxlength', 'Number');
    $definition->addAttribute('iframe', 'allow', 'Text');
    $definition->addAttribute('iframe', 'loading', 'Enum#eager,lazy');
    $definition->addAttribute(
        'iframe',
        'referrerpolicy',
        'Enum#no-referrer,no-referrer-when-downgrade,origin,origin-when-cross-origin,same-origin,strict-origin,strict-origin-when-cross-origin,unsafe-url'
    );
    $definition->addAttribute('iframe', 'allowfullscreen', 'Bool#allowfullscreen');

    return (new HTMLPurifier($config))->purify($tresc);
}

function ListaPodstron(PDO $pdo): string
{
    if (!wymagajLogowania()) {
        return '';
    }

    $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id');
    $html = '<div class="admin-pages-list">';

    while ($strona = $stmt->fetch()) {
        $id = (string) $strona['id'];
        $html .= '<article class="admin-page-box">'
            . '<h2>' . esc((string) $strona['page_title']) . '</h2>'
            . '<p><strong>ID:</strong> ' . esc($id) . '</p>'
            . '<p><strong>Alias:</strong> ' . esc((string) $strona['alias']) . '</p>'
            . '<p><strong>Status:</strong> '
            . ((int) $strona['status'] === 1 ? 'Opublikowana' : 'Szkic') . '</p>'
            . '<nav class="admin-page-actions" aria-label="Akcje dla podstrony '
            . esc((string) $strona['page_title']) . '">'
            . '<a href="admin.php?akcja=edytuj&amp;id=' . esc($id) . '">Edytuj</a>'
            . '<a href="admin.php?akcja=usun&amp;id=' . esc($id) . '">Usuń</a>'
            . '</nav></article>';
    }

    return $html . '</div>';
}

function EdytujPodstrone(array $strona): string
{
    if (!wymagajLogowania()) {
        return '';
    }
    return '<h2>Edytuj podstronę</h2>' . FormularzPodstrony($strona, 'zapisz');
}

function DodajNowaPodstrone(array $strona): string
{
    if (!wymagajLogowania()) {
        return '';
    }
    return '<h2>Nowa podstrona</h2>' . FormularzPodstrony($strona, 'dodaj', true);
}

function UsunPodstrone(array $strona): string
{
    if (!wymagajLogowania()) {
        return '';
    }
    if ($strona['alias'] === 'glowna') {
        return '<p role="alert" class="blad">Strony głównej nie można usunąć.</p>';
    }

    return '<h2>Usuń podstronę</h2><p>Czy na pewno usunąć stronę '
        . '<strong>' . esc((string) $strona['id']) . ' – ' . esc((string) $strona['page_title'])
        . '</strong>?</p><form action="admin.php" method="post" class="admin-form">'
        . '<input type="hidden" name="akcja" value="usun">'
        . '<input type="hidden" name="csrf_admin" value="' . esc($_SESSION['csrf_admin']) . '">'
        . '<input type="hidden" name="id" value="' . esc((string) $strona['id']) . '">'
        . '<button type="submit">Potwierdź usunięcie</button></form>'
        . '<p><a href="admin.php">Anuluj</a></p>';
}

try {
    require_once __DIR__ . '/../vendor/autoload.php';
    $pdoAuth = require __DIR__ . '/cfg_auth.php';
    require __DIR__ . '/cfg_admin.php';

    wymagajLogowania();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_admin'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['csrf_admin'], $token)) {
            $http_status = 403;
            $blad_zapisu = 'Nieprawidłowy token CSRF.';
        } else {
            $akcjaPost = $_POST['akcja'] ?? null;
            $dozwolonePost = ['zaloguj', 'wyloguj', 'zapisz', 'dodaj', 'usun'];
            if (!is_string($akcjaPost) || !in_array($akcjaPost, $dozwolonePost, true)) {
                $http_status = 400;
                $blad_zapisu = 'Nieprawidłowe żądanie.';
            } elseif ($akcjaPost === 'zaloguj') {
                $login = $_POST['username'] ?? null;
                $haslo = $_POST['password'] ?? null;
                $login = is_string($login) ? trim($login) : null;
                $dlugoscLoginu = $login === null ? null : dlugoscUtf8($login);

                if ($dlugoscLoginu === null || $dlugoscLoginu < 1 || $dlugoscLoginu > 100
                    || !is_string($haslo) || $haslo === '' || preg_match('//u', $haslo) !== 1) {
                    $http_status = 400;
                    $blad_logowania = 'Podaj poprawny login i hasło.';
                } else {
                    $stmtAdmin = $pdoAuth->prepare(
                        'SELECT id, login, password_hash, session_version '
                        . 'FROM admin_accounts WHERE login = :login LIMIT 1'
                    );
                    $stmtAdmin->execute(['login' => $login]);
                    $adminRekord = $stmtAdmin->fetch();

                    if ($adminRekord !== false && password_verify($haslo, $adminRekord['password_hash'])) {
                        session_regenerate_id(true);
                        $_SESSION['admin_zalogowany'] = true;
                        $_SESSION['admin_id'] = (int) $adminRekord['id'];
                        $_SESSION['admin_session_version'] = (int) $adminRekord['session_version'];
                        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                        header('Location: admin.php', true, 303);
                        exit;
                    } else {
                        $http_status = 400;
                        $blad_logowania = 'Nieprawidłowy login lub hasło';
                    }
                }
            } elseif ($akcjaPost === 'wyloguj') {
                if (!wymagajLogowania()) {
                    $http_status = 403;
                    $blad_logowania = 'Brak dostępu.';
                } else {
                    unset(
                        $_SESSION['admin_zalogowany'],
                        $_SESSION['admin_id'],
                        $_SESSION['admin_session_version'],
                        $_SESSION['csrf_admin']
                    );
                    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                    session_regenerate_id(true);
                    header('Location: admin.php', true, 303);
                    exit;
                }
            } elseif (!wymagajLogowania()) {
                $http_status = 403;
                $blad_zapisu = 'Brak dostępu do operacji zapisu.';
            } elseif ($akcjaPost === 'usun') {
                $id = odczytajId($_POST['id'] ?? null);
                if ($id === false) {
                    $http_status = 400;
                    $blad_zapisu = 'Id musi być dodatnią liczbą całkowitą.';
                } else {
                    $strona = pobierzPodstrone($pdo, $id);
                    if ($strona === null) {
                        $http_status = 404;
                        $blad_zapisu = 'Nie znaleziono strony o podanym ID.';
                    } elseif ($strona['alias'] === 'glowna') {
                        $http_status = 409;
                        $blad_zapisu = 'Strony głównej nie można usunąć.';
                    } else {
                        $stmt = $pdo->prepare('DELETE FROM page_list WHERE id = :id');
                        $stmt->execute(['id' => $id]);
                        header('Location: admin.php?usunieto=1', true, 303);
                        exit;
                    }
                }
            } else {
                $tytulRaw = $_POST['page_title'] ?? null;
                $trescRaw = $_POST['page_content'] ?? null;
                $statusRaw = $_POST['status'] ?? null;
                $status = 0;

                if (array_key_exists('status', $_POST)) {
                    if (is_string($statusRaw) && $statusRaw === '1') {
                        $status = 1;
                    } else {
                        $http_status = 400;
                        $blad_zapisu = 'Nieprawidłowa wartość publikacji.';
                    }
                }

                $aliasRaw = $_POST['alias'] ?? null;
                if ($akcjaPost === 'dodaj') {
                    $nowaStrona = [
                        'page_title' => is_string($tytulRaw) ? trim($tytulRaw) : '',
                        'alias' => is_string($aliasRaw) ? $aliasRaw : '',
                        'page_content' => is_string($trescRaw) ? $trescRaw : '',
                        'status' => $status === 1,
                    ];
                }

                $tytul = is_string($tytulRaw) ? trim($tytulRaw) : null;
                $dlugoscTytulu = $tytul === null ? null : dlugoscUtf8($tytul);
                if ($http_status === 200 && ($dlugoscTytulu === null || $dlugoscTytulu < 1 || $dlugoscTytulu > 255)) {
                    $http_status = 400;
                    $blad_zapisu = 'Tytuł musi mieć od 1 do 255 znaków.';
                } elseif ($http_status === 200 && (!is_string($trescRaw) || preg_match('//u', $trescRaw) !== 1)) {
                    $http_status = 400;
                    $blad_zapisu = 'Treść musi być tekstem UTF-8.';
                } elseif ($http_status === 200 && $akcjaPost === 'dodaj'
                    && (!is_string($aliasRaw) || preg_match('/\A[a-z0-9-]{1,20}\z/', $aliasRaw) !== 1)) {
                    $http_status = 400;
                    $blad_zapisu = 'Alias musi mieć od 1 do 20 znaków: małe litery, cyfry lub łączniki.';
                }

                if ($http_status === 200) {
                    $tresc = OczyscHtml($trescRaw);
                    if (trim($tresc) === '' || strlen($tresc) > 60000) {
                        $http_status = 400;
                        $blad_zapisu = 'Oczyszczona treść musi być niepusta i mieć maksymalnie 60 000 bajtów.';
                    } elseif ($akcjaPost === 'dodaj') {
                        $stmt = $pdo->prepare(
                            'INSERT INTO page_list (alias, page_title, page_content, status) '
                            . 'VALUES (:alias, :page_title, :page_content, :status)'
                        );
                        try {
                            $stmt->execute([
                                'alias' => $aliasRaw,
                                'page_title' => $tytul,
                                'page_content' => $tresc,
                                'status' => $status,
                            ]);
                        } catch (PDOException $e) {
                            if (($e->errorInfo[1] ?? null) === 1062) {
                                $http_status = 409;
                                $blad_zapisu = 'Taki alias już istnieje.';
                            } else {
                                throw $e;
                            }
                        }
                        if ($http_status === 200) {
                            header('Location: admin.php?dodano=1', true, 303);
                            exit;
                        }
                    } else {
                        $id = odczytajId($_POST['id'] ?? null);
                        if ($id === false) {
                            $http_status = 400;
                            $blad_zapisu = 'Id musi być dodatnią liczbą całkowitą.';
                        } else {
                            $strona = pobierzPodstrone($pdo, $id);
                            if ($strona === null) {
                                $http_status = 404;
                                $blad_zapisu = 'Nie znaleziono strony o podanym ID.';
                            } elseif ($strona['alias'] === 'glowna' && $status !== 1) {
                                $http_status = 409;
                                $blad_zapisu = 'Strony głównej nie można wyłączyć.';
                            } else {
                                $stmt = $pdo->prepare(
                                    'UPDATE page_list SET page_title = :page_title, '
                                    . 'page_content = :page_content, status = :status WHERE id = :id'
                                );
                                $stmt->execute([
                                    'page_title' => $tytul,
                                    'page_content' => $tresc,
                                    'status' => $status,
                                    'id' => $id,
                                ]);
                                header('Location: admin.php?zapisano=1&id=' . $id, true, 303);
                                exit;
                            }
                        }
                    }
                }
            }
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        $http_status = 400;
        $blad_zapisu = 'Nieobsługiwana metoda żądania.';
    }

    $zalogowany = wymagajLogowania();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $akcja = $_GET['akcja'] ?? 'lista';
        $dozwoloneGet = ['lista', 'edytuj', 'dodaj', 'usun'];
        if (!is_string($akcja) || !in_array($akcja, $dozwoloneGet, true)) {
            $http_status = 400;
            $blad_zapisu = 'Nieznana operacja.';
        } elseif ($akcja !== 'lista' && !$zalogowany) {
            $http_status = 403;
            $blad_logowania = 'Zaloguj się, aby otworzyć tę stronę.';
        } elseif ($zalogowany) {
            $stronyHtml = ListaPodstron($pdo);
            if ($akcja === 'dodaj') {
                $widokHtml = DodajNowaPodstrone($nowaStrona);
            } elseif ($akcja === 'edytuj' || $akcja === 'usun') {
                $id = odczytajId($_GET['id'] ?? null);
                if ($id === false) {
                    $http_status = 400;
                    $blad_zapisu = 'Id musi być dodatnią liczbą całkowitą.';
                } else {
                    $strona = pobierzPodstrone($pdo, $id);
                    if ($strona === null) {
                        $http_status = 404;
                        $blad_zapisu = 'Nie znaleziono strony o podanym ID.';
                    } elseif ($akcja === 'usun' && $strona['alias'] === 'glowna') {
                        $http_status = 409;
                        $blad_zapisu = 'Strony głównej nie można usunąć.';
                    } elseif ($akcja === 'edytuj') {
                        $widokHtml = EdytujPodstrone($strona);
                    } else {
                        $widokHtml = UsunPodstrone($strona);
                    }
                }
            }
        }
    } elseif ($zalogowany) {
        $stronyHtml = ListaPodstron($pdo);
        if (($_POST['akcja'] ?? null) === 'dodaj') {
            $widokHtml = DodajNowaPodstrone($nowaStrona);
        } elseif (($_POST['akcja'] ?? null) === 'zapisz') {
            $id = odczytajId($_POST['id'] ?? null);
            if ($id !== false) {
                $strona = pobierzPodstrone($pdo, $id);
                if ($strona !== null) {
                    $strona['page_title'] = is_string($_POST['page_title'] ?? null)
                        ? trim($_POST['page_title']) : '';
                    $strona['page_content'] = is_string($_POST['page_content'] ?? null)
                        ? $_POST['page_content'] : '';
                    $strona['status'] = isset($_POST['status']) && $_POST['status'] === '1';
                    $widokHtml = EdytujPodstrone($strona);
                }
            }
        }
    }
} catch (PDOException $e) {
    error_log('Błąd PDO w panelu administratora [' . $e->getCode() . ']: ' . $e->getMessage());
    $http_status = 500;
    $blad_zapisu = 'Wystąpił błąd serwera. Spróbuj ponownie później.';
}

if ($http_status !== 200) {
    http_response_code($http_status);
}
?>
<!doctype html>
<html lang="pl" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TechPunkt – Panel CMS</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="../js/main.js" defer></script>
</head>
<body>
    <button type="button" id="theme-toggle" aria-pressed="false" aria-label="Przełącz tryb ciemny">
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" aria-hidden="true"><path d="M338.5-338.5Q280-397 280-480t58.5-141.5Q397-680 480-680t141.5 58.5Q680-563 680-480t-58.5 141.5Q563-280 480-280t-141.5-58.5ZM200-440H40v-80h160v80Zm720 0H760v-80h160v80ZM440-760v-160h80v160h-80Zm0 720v-160h80v160h-80ZM256-650l-101-97 57-59 96 100-52 56Zm492 496-97-101 53-55 101 97-57 59Zm-98-550 97-101 59 57-100 96-56-52ZM154-212l101-97 55 53-97 101-59-57Z"/></svg>
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" aria-hidden="true"><path d="M480-120q-150 0-255-105T120-480q0-150 105-255t255-105q14 0 27.5 1t26.5 3q-41 29-65.5 75.5T444-660q0 90 63 153t153 63q55 0 101-24.5t75-65.5q2 13 3 26.5t1 27.5q0 150-105 255T480-120Zm0-80q88 0 158-48.5T740-375q-20 5-40 8t-40 3q-123 0-209.5-86.5T364-660q0-20 3-40t8-40q-78 32-126.5 102T200-480q0 116 82 198t198 82Zm-10-270Z"/></svg>
    </button>
    <main class="kontener admin-page">
        <?php if ($zalogowany): ?>
            <header class="admin-header">
                <h1>Panel CMS – Zarządzanie stronami</h1>
                <form action="admin.php" method="post" class="logout-form">
                    <input type="hidden" name="akcja" value="wyloguj">
                    <input type="hidden" name="csrf_admin" value="<?= esc($_SESSION['csrf_admin']) ?>">
                    <button type="submit">Wyloguj</button>
                </form>
            </header>
            <section class="admin-content">
                <?php if ($blad_zapisu !== ''): ?>
                    <p class="blad" role="alert"><?= esc($blad_zapisu) ?></p>
                <?php endif; ?>
                <?php if (isset($_GET['dodano']) && $_GET['dodano'] === '1'): ?>
                    <p role="status">Nowa podstrona została dodana.</p>
                <?php elseif (isset($_GET['zapisano']) && $_GET['zapisano'] === '1'): ?>
                    <p role="status">Zmiany zostały zapisane pomyślnie.</p>
                <?php elseif (isset($_GET['usunieto']) && $_GET['usunieto'] === '1'): ?>
                    <p role="status">Podstrona została usunięta.</p>
                <?php endif; ?>
                <?= $stronyHtml ?>
                <p><a href="admin.php?akcja=dodaj">Nowa podstrona</a></p>
                <?= $widokHtml ?>
                <p><a href="../index.php">Wróć do sklepu</a></p>
            </section>
        <?php else: ?>
            <?php
            ?>
            <?= FormularzLogowania(
                $blad_logowania !== '' ? $blad_logowania : $blad_zapisu,
                (($_GET['zmieniono'] ?? null) === '1')
                    ? 'Hasło zostało zmienione. Możesz zalogować się do panelu.'
                    : ''
            ) ?>
        <?php endif; ?>
    </main>
</body>
</html>
