# TechPunkt – Sklep i Panel CMS (v1.7 – Kontakt i reset hasła)

Projekt sklepu internetowego **TechPunkt** z autorskim panelem administracyjnym CMS (`admin/admin.php`), rozbudowany w ramach **Laboratorium 8** o publiczny formularz kontaktowy (`contact.php`), moduł resetowania hasła administratora (`admin/reset_hasla.php`) oraz bezpieczną wysyłkę wiadomości e-mail przez SMTP (`PHPMailer`).

## 1. Wymagania i instalacja po sklonowaniu repozytorium

### Środowisko i lokalizacja projektu

* **XAMPP** (Apache + MySQL/MariaDB, PHP 8.x z włączonymi rozszerzeniami `pdo_mysql`, `mbstring`, `openssl`, `zip`).
* Umieść pliki projektu w katalogu **`htdocs/lab8`** (np. `D:\xampp\htdocs\lab8`), aby aplikacja była dostępna pod adresem **`http://localhost/lab8/`**.
* **Mailpit** – lokalny serwer przechwytujący pocztę SMTP do testowania formularza kontaktowego oraz linków resetowania hasła. Uruchom go w terminalu poleceniem:

```bash
mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```

*(Serwer SMTP nasłuchuje wówczas na `127.0.0.1:1025`, a panel podglądu odebranych wiadomości jest dostępny w przeglądarce pod adresem `http://127.0.0.1:8025` / `http://localhost:8025`).*

### Instalacja zależności (Composer)

Po sklonowaniu repozytorium zainstaluj zależności zdefiniowane w `composer.json` i `composer.lock` (biblioteki **`ezyang/htmlpurifier`** oraz **`phpmailer/phpmailer`**):

```bash
composer install
```

*(Jeśli Composer nie jest zainstalowany globalnie w systemie, w katalogu głównym projektu uruchom `php composer.phar install` lub `D:\xampp\php\php.exe composer.phar install`).*

## 2. Odtworzenie bazy danych, kont MySQL i konfiguracji

### Import schematu i danych (`page_list` oraz `admin_accounts`)

W katalogu `sql/` znajdują się trzy pliki SQL:

* **`seed.sql`** – kompletny zrzut zawierający strukturę tabeli `page_list` (z indeksem `UNIQUE` na kolumnie `alias`) oraz początkowe rekordy podstron (`glowna`, `szkic`, `kontakt`, `produkt`, `filmy`).
* **`schema.sql`** – służy wyłącznie do utworzenia samej pustej struktury tabeli `page_list` bez danych.
* **`08_admin.sql`** – migracja z Laboratorium 8 tworząca tabelę `admin_accounts` do obsługi konta administratora, skrótów haseł (`password_hash`), wersji sesji (`session_version`) oraz jednorazowych tokenów resetu hasła (`reset_token_hash`, `reset_expires_at`).

Aby odtworzyć bazę:

1. Uruchom usługi **Apache** oraz **MySQL** w panelu sterowania XAMPP.
2. Otwórz phpMyAdmin (`http://localhost/phpmyadmin`), utwórz pustą bazę danych `moja_strona` (kodowanie `utf8mb4_polish_ci`) i zaimportuj do niej **`seed.sql`** *(nie importuj `schema.sql` i `seed.sql` razem, aby uniknąć błędu `Table 'page_list' already exists`)*.
3. Następnie zaimportuj plik **`sql/08_admin.sql`**, aby utworzyć strukturę tabeli `admin_accounts`.

### Utworzenie kont MySQL z zasadą najmniejszych uprawnień oraz konta administratora

W zakładce **SQL** w phpMyAdmin wykonaj poniższe polecenia (podstawiając własne, silne hasła w miejsce znaczników `<...>` – nazwy kont muszą być spójne z lokalnymi plikami konfiguracyjnymi):

```sql
-- 1. Konto publiczne (tylko odczyt podstron dla sklepu)
CREATE USER 'local_usr'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ODCZYTU>';
GRANT SELECT ON moja_strona.page_list TO 'local_usr'@'localhost';

-- 2. Konto panelu administratora (operacje CRUD na page_list)
CREATE USER 'cms_admin'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ADMINA_BAZY>';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona.page_list TO 'cms_admin'@'localhost';

-- 3. Konto modułu autoryzacji / resetu hasła (wyłącznie SELECT i UPDATE na admin_accounts)
CREATE USER 'cms_auth'@'localhost' IDENTIFIED BY '<SILNE_HASLO_AUTH_BAZY>';
GRANT SELECT, UPDATE ON moja_strona.admin_accounts TO 'cms_auth'@'localhost';

FLUSH PRIVILEGES;
```

Ponieważ skrypt `sql/08_admin.sql` tworzy wyłącznie strukturę tabeli `admin_accounts` (bez wstawiania rekordów), a konto `cms_auth` nie ma uprawnienia `INSERT`, dodaj jednorazowo lokalne konto administratora z dotychczasowym loginem (`cms_admin`) z poziomu konta administracyjnego bazy (`root`) w phpMyAdmin. Wygeneruj najpierw bezpieczny skrót hasła w PHP (minimum 12 znaków):

```bash
php -r "echo password_hash('<SILNE_HASLO_ADMINA_MIN_12_ZNAKOW>', PASSWORD_DEFAULT) . PHP_EOL;"
```

Następnie w zakładce **SQL** w phpMyAdmin wstaw rekord konta z fikcyjnym adresem e-mail:

```sql
INSERT INTO moja_strona.admin_accounts (login, email, password_hash, session_version)
VALUES ('cms_admin', 'admin@techpunkt.local', '<WYGENEROWANY_HASH_HASLA>', 1);
```

### Pliki konfiguracyjne i podział połączeń PDO

Pliki konfiguracyjne z danymi wrażliwymi (`cfg.php`, `cfg_mail.php`, `admin/cfg_admin.php`, `admin/cfg_auth.php`) są wykluczone z repozytorium Git za pomocą pliku **`.gitignore`**, dzięki czemu lokalne hasła i ustawienia nie trafiają do commitów. Utwórz je lokalnie na podstawie szablonów `.example.php`:

1. Skopiuj `cfg.example.php` jako **`cfg.php`** (konto `local_usr`) – ustawia zmienną **`$pdo`**, która służy wyłącznie do **odczytu opublikowanych podstron** w publicznej części sklepu (`index.php`, `showpage.php`).
2. Skopiuj `admin/cfg_admin.example.php` jako **`admin/cfg_admin.php`** (konto `cms_admin`) – ustawia zmienną **`$pdo`**, która odpowiada za **zapis, edycję i usuwanie podstron** (`INSERT`, `UPDATE`, `DELETE` na `page_list`) w panelu `admin/admin.php`.
3. Skopiuj `admin/cfg_auth.example.php` jako **`admin/cfg_auth.php`** (konto `cms_auth`) – zwraca osobny obiekt połączenia PDO poprzez **`return new PDO(...)`**, który obsługuje **konto administratora, weryfikację logowania, kontrolę `session_version` oraz proces resetowania hasła** w tabeli `admin_accounts`.
4. Skopiuj `cfg_mail.example.php` jako **`cfg_mail.php`** i uzupełnij parametry serwera SMTP (dla Mailpit: host `127.0.0.1`, port `1025`, adres nadawcy i odbiorcy).

## 3. Działanie i przepływ żądań `POST`

### Zapis, usuwanie podstron oraz kontrola `session_version` w `admin/admin.php`

```text
POST / GET (operacje w admin.php)
1. Sprawdź token CSRF (hash_equals)                   -> brak/niezgodny: 403
2. Sprawdź, czy akcja znajduje się na białej liście    -> nieznana akcja: 400
   (jeśli akcja == 'zaloguj': weryfikuj login/hasło przez PDO z cfg_auth.php,
    zapisz aktualne session_version w sesji, regeneruj ID sesji -> 303 lub 400)
3. SPRAWDŹ UPRAWNIENIA (czyZalogowany + zgodność session_version z bazą):
   - przed wyświetleniem chronionego widoku CMS oraz przed wykonaniem zapisu/usunięcia
     pobierz session_version z admin_accounts i porównaj z wartością w sesji
   - w przypadku rozbieżności (np. po resecie hasła w innej sesji) usuń wyłącznie
     stan logowania administratora (zachowując wybór produktu z lab4 w $_SESSION['ostatni_wybor']) -> 403 / formularz logowania
   (jeśli akcja == 'wyloguj': usuń flagę admina, regeneruj ID sesji -> 303)
4. Zwaliduj dane wejściowe (id, tytuł, alias, status)  -> błędny format/zakres: 400
5. Oczyść HTML przez HTMLPurifier i sprawdź rozmiar    -> pusta lub >60 000 B: 400
6. Sprawdź warunki biznesowe i wykonaj PDO ($pdo z cfg_admin.php -> prepare/execute):
   - brak rekordu o podanym id (edycja/usuwanie)       -> 404
   - próba usunięcia lub wyłączenia strony 'glowna'    -> 409
   - próba dodania istniejącego aliasu (SQLSTATE 1062) -> 409
   - nieoczekiwany błąd połączenia/bazy PDO            -> 500 (szczegóły tylko w error_log)
7. Sukces: przekierowanie PRG (Location: admin.php?..., 303) + exit
```

### Plan przebiegu formularza kontaktowego (`contact.php`) i wspólny mechanizm `WyslijSmtp()`

* W pliku `contact.php` wydzielono uniwersalną funkcję wysyłki poczty opartą o `PHPMailer` (**`WyslijSmtp()`**), korzystającą z ustawień w `cfg_mail.php`. Funkcja ta stanowi wspólny mechanizm wysyłki SMTP gotowy do ponownego użycia w powiadomieniach sklepu (Laboratorium 9).
* Ochrona przed wstrzykiwaniem nagłówków (*Email Header Injection*) jest realizowana poprzez użycie stałego tematu wiadomości w nagłówku e-maila z konfiguracji, natomiast temat wpisany przez klienta jest umieszczany wyłącznie w treści wiadomości (oraz adres klienta trafia do `Reply-To` po walidacji `FILTER_VALIDATE_EMAIL`).

```text
POST (contact.php -> WyslijMailKontakt)
1. Sprawdź token CSRF formularza kontaktowego (hash_equals)       -> brak/niezgodny: 403
2. Sprawdź limit czasowy w sesji (maks. 1 próba na 30 sekund)     -> zbyt szybko: 429
3. Zwaliduj dane wejściowe (typy skalarne, niepuste pola, długość,
   poprawny format e-maila przez FILTER_VALIDATE_EMAIL)           -> błąd walidacji: 400 (zachowaj dane w formularzu)
4. Zbuduj wiadomość (stały temat w nagłówku, temat klienta w treści,
   Reply-To na adres klienta) i wywołaj WyslijSmtp()
   - błąd połączenia / wyjątek PHPMailer (np. wyłączony Mailpit)  -> szczegóły do error_log, zwróć 503
5. Sukces: zapisz znacznik czasu w sesji, przekierowanie PRG (303) -> GET 200 z potwierdzeniem
```

### Plan przebiegu resetu hasła administratora (`admin/reset_hasla.php`)

Strona `admin/reset_hasla.php` wysyła nagłówki bezpieczeństwa zawierające **`Cache-Control: no-store`** (pełny nagłówek: `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`) oraz **`Referrer-Policy: no-referrer`**, aby zapobiec zapisywaniu formularza w pamięci podręcznej przeglądarki oraz wyciekowi tokenu z parametru URL w nagłówku `Referer`.

```text
ETAP 1: Żądanie linku resetującego (POST w admin/reset_hasla.php)
1. Sprawdź token CSRF (hash_equals)                               -> brak/niezgodny: 403
2. Sprawdź osobny limit czasowy w sesji (1 próba na 30 sekund)    -> zbyt szybko: 429
3. Zwaliduj format adresu e-mail (FILTER_VALIDATE_EMAIL)          -> niepoprawny format: 400
4. Wyszukaj konto w admin_accounts przez PDO z cfg_auth.php:
   - jeśli konto istnieje: wygeneruj kod (random_bytes), zapisz w bazie jego skrót
     SHA-256 (reset_token_hash) oraz czas wygaśnięcia UTC + 15 minut (reset_expires_at),
     nadpisując ewentualny poprzedni token; wyślij link przez WyslijSmtp()
     (ewentualny błąd SMTP zapisz tylko do error_log bez ujawniania użytkownikowi)
5. Zawsze wykonaj przekierowanie PRG (303) -> GET 200 z jednolitym komunikatem:
   "Jeśli adres należy do konta, sprawdź skrzynkę"

ETAP 2: Ustawienie nowego hasła (GET / POST w admin/reset_hasla.php z parametrem kodu w URL)
1. Walidacja formatu kodu z parametru URL:
   - sprawdź, czy kod ma dokładnie 64 znaki szesnastkowe (ctype_xdigit / długość 64) -> niepoprawny format: 400
2. GET: zweryfikuj obecność rekordu o pasującym skrócie kodu i reset_expires_at > UTC_TIMESTAMP()
   - brak, kod zużyty, zastąpiony lub wygasły (> 15 min)          -> 400 (bez ujawniania szczegółów)
   - poprawny i ważny: wyświetl formularz zmiany hasła (200) bez zużywania tokenu
3. POST (obsługa w admin/reset_hasla.php):
   - sprawdź poprawność formatu kodu (64 znaki hex) oraz token CSRF (hash_equals) -> błąd formatu: 400, brak/niezgodny CSRF: 403
   - zwaliduj nowe hasło: długość min. 12 znaków i maks. 72 bajty
     (limit algorytmu bcrypt) oraz zgodność obu pól hasła         -> błąd walidacji: 400
   - jednorazowość linku realizowana jest bezpośrednio w admin/reset_hasla.php
     poprzez pojedyncze, atomowe zapytanie SQL:
     UPDATE admin_accounts
     SET password_hash = :hash,
         session_version = session_version + 1,
         reset_token_hash = NULL,
         reset_expires_at = NULL
     WHERE reset_token_hash = :token_hash
       AND reset_expires_at > UTC_TIMESTAMP()
   - sprawdź rowCount() === 1 (gwarancja jednorazowości użycia linku):
     * rowCount() !== 1 (link zużyty/wygasły w międzyczasie)      -> 400
     * rowCount() === 1: przekierowanie PRG (303) do admin.php z komunikatem sukcesu
```

## 4. Scenariusze testowe (weryfikacja poprawności)

Testy wykonano lokalnie na serwerze **XAMPP** (Apache + MariaDB) w katalogu `http://localhost/lab8/` z uruchomionym **Mailpit** (`http://127.0.0.1:8025`), podglądem zapytań i nagłówków HTTP w narzędziach deweloperskich przeglądarki (**DevTools -> Sieć / Network**) oraz weryfikacją stanu tabel `page_list` i `admin_accounts` w **phpMyAdmin**.

### Próba 0: Sprawdzenie środowiska bazowego przed zmianami (kopia z Laboratorium 7)

* **Kroki:** Po skopiowaniu projektu z Laboratorium 7 do katalogu `htdocs/lab8` uruchom `http://localhost/lab8/` oraz `http://localhost/lab8/admin/admin.php`, sprawdź odczyt podstron w sklepie oraz logowanie i zapis zmian w panelu CMS przed rozpoczęciem prac nad Laboratorium 8.
* **Wynik oczekiwany:** Kopia projektu działa poprawnie w nowym katalogu `htdocs/lab8` – podstrony wczytują się z bazy danych, a logowanie i edycja treści w panelu CMS działają bez błędów.
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — przed wprowadzeniem zmian z Laboratorium 8 odczyt podstron przez `$pdo` oraz operacje zapisu w `admin/admin.php` działały prawidłowo pod adresem `http://localhost/lab8/`.

### Próba 1: Kontakt i odświeżenie

* **Kroki:** Otwórz `index.php?idp=kontakt`, wypełnij wszystkie pola formularza tekstem zawierającym polskie znaki (`ąęćłńóśźż`), wyślij formularz (`POST`), sprawdź odebraną wiadomość w **Mailpit** (`http://127.0.0.1:8025`), a następnie naciśnij `F5` (odśwież stronę) w przeglądarce.
* **Wynik oczekiwany:** W Mailpit pojawia się dokładnie jedna wiadomość z poprawnym kodowaniem UTF-8 oraz prawidłowymi nagłówkami `From`, `To` (z konfiguracji `cfg_mail.php`) i `Reply-To` (adres wpisany przez klienta; temat klienta znajduje się w treści wiadomości). W zakładce Sieć widać `POST 303`, a po nim `GET 200`; odświeżenie `F5` wykonuje wyłącznie `GET` i nie wysyła drugiej wiadomości.
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — wiadomość z polskimi znakami dotarła do Mailpit z poprawnymi polami `From`, `To` oraz `Reply-To` (ze stałym tematem w nagłówku i tematem klienta w treści), w zakładce Sieć zarejestrowano sekwencję `POST 303` -> `GET 200`, a odświeżenie strony nie spowodowało ponownej wysyłki.

### Próba 2: Błędne dane kontaktowe, CSRF i limit wysyłki

* **Kroki:** Na stronie `index.php?idp=kontakt` wyślij formularz z błędnym adresem e-mail (`jan@blad`), następnie z pustym tematem/treścią oraz z tablicą w polu (np. `email[]=test@test.pl`), a także z usuniętym lub zmodyfikowanym tokenem CSRF. Na koniec wyślij poprawny formularz i natychmiast (przed upływem 30 sekund) wyślij go ponownie.
* **Wynik oczekiwany:** Błędny e-mail, puste pole lub tablica zwracają kod HTTP `400` z zachowaniem wpisanych wcześniej wartości (zakodowanych przez `htmlspecialchars()`). Brak lub niezgodność tokenu CSRF zwraca `403`. Ponowna próba wysyłki przed upływem 30 sekund zostaje odrzucona kodem HTTP `429`.
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — niepoprawne dane zwróciły status `400 Bad Request` bez utraty danych w formularzu, błędny token CSRF zwrócił `403 Forbidden`, a zbyt szybka ponowna próba wysyłki zwróciła `429 Too Many Requests`.

### Próba 3: Awaria poczty kontaktowej

* **Kroki:** Zatrzymaj lokalny serwer **Mailpit** w terminalu (`Ctrl+C`), odczekaj ponad 30 sekund od poprzedniej próby (aby nie zadziałał limit `429`), wypełnij poprawnie formularz kontaktowy i wyślij go (`POST`). Po sprawdzeniu wyniku ponownie uruchom Mailpit.
* **Wynik oczekiwany:** Aplikacja przechwytuje wyjątek połączenia SMTP, zwraca kod HTTP `503` oraz wyświetla bezpieczny, ogólny komunikat o chwilowej niedostępności usługi pocztowej (bez ujawniania danych konfiguracji ani śladu stosu).
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — przy wyłączonym Mailpit zakładka Sieć zarejestrowała odpowiedź `503 Service Unavailable` i ogólny komunikat błędu na stronie, a szczegóły błędu trafiły wyłącznie do logu serwera.

### Próba 4: Prośba o link resetujący hasło i nagłówki odpowiedzi

* **Kroki:** Wejdź na `admin/reset_hasla.php` i sprawdź w zakładce Sieć nagłówki odpowiedzi HTTP (`Cache-Control` i `Referrer-Policy`). Wyślij prośbę o reset dla nieistniejącego adresu e-mail, po odczekaniu 30 sekund dla poprawnego adresu e-mail z tabeli `admin_accounts`, a następnie sprawdź również ponowną wysyłkę przed upływem 30 sekund oraz próbę z wyłączonym Mailpit (po czym uruchom ponownie Mailpit). Zweryfikuj skrzynkę Mailpit oraz rekord w `admin_accounts` w phpMyAdmin.
* **Wynik oczekiwany:** Nagłówek odpowiedzi zawiera `Cache-Control: no-store` (wraz z dyrektywami wyłączającymi buforowanie) oraz `Referrer-Policy: no-referrer`. Zarówno dla znanego, jak i nieznanego adresu (oraz w przypadku awarii SMTP) po przekierowaniu `303` wyświetlany jest identyczny komunikat: *„Jeśli adres należy do konta, sprawdź skrzynkę”* (zbyt szybka próba zwraca `429`). Mailpit odbiera wiadomość z linkiem wyłącznie dla istniejącego konta, wiadomość nie zawiera hasła, a w bazie zapisany jest jedynie 64-znakowy skrót SHA-256 kodu (`reset_token_hash`) i data wygaśnięcia w UTC (+15 min).
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — nagłówek odpowiedzi zawierał `no-store` (`Cache-Control: no-store, no-cache, must-revalidate, max-age=0`) oraz `Referrer-Policy: no-referrer`; dla nieistniejącego adresu, poprawnego adresu oraz przy zatrzymanym Mailpit po `303` -> `200` wyświetlono dokładnie ten sam neutralny komunikat, szybka ponowna próba zwróciła `429`, wiadomość z linkiem dotarła do Mailpit tylko dla konta z bazy przy działającym SMTP, a w `admin_accounts` zapisano wyłącznie skrót tokenu bez jawnego hasła.

### Próba 5: Zmiana hasła i unieważnienie poprzedniej sesji

* **Kroki:** W oknie A przeglądarki zaloguj się do panelu `admin/admin.php` oraz wybierz produkt w katalogu sklepu (`index.php`, zapis do `$_SESSION['ostatni_wybor']`). W oknie B (tryb prywatny) otwórz link resetujący z Mailpit dwukrotnie metodą `GET`, a następnie ustaw nowe hasło (min. 12 znaków, maks. 72 bajty) i wyślij formularz `POST`. Spróbuj zalogować się starym i nowym hasłem oraz odśwież panel CMS i sklep w oknie A.
* **Wynik oczekiwany:** Dwa wejścia przez `GET` wyświetlają formularz zmiany hasła i nie zużywają tokenu. Po zapisie nowego hasła (atomowy `UPDATE` w `admin/reset_hasla.php` z `rowCount() === 1`) w `admin_accounts` rośnie `session_version`, a pola resetu zostają wyczyszczone do `NULL` i następuje `303` do `admin.php`. Stare hasło nie pozwala się zalogować, nowe działa poprawnie, natomiast sesja w oknie A traci dostęp do panelu CMS (wymagane ponowne logowanie), zachowując jednocześnie wybór produktu z lab4 (`ostatni_wybor`) w sesji sklepu.
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — dwukrotne otwarcie linku przez `GET` nie unieważniło go, zmiana hasła zinkrementowała `session_version` i wyzerowała pola resetu z przekierowaniem `303` do `admin.php`, stare hasło zostało odrzucone, nowe zalogowało do panelu, a sesja w oknie A utraciła dostęp do CMS przy zachowaniu wyboru produktu z lab4 (`ostatni_wybor`).

### Próba 6: Ważność, format i jednorazowość linku resetującego

* **Kroki:** Spróbuj otworzyć link zużyty w poprzedniej próbie oraz link z niepoprawnym formatem kodu (innym niż 64 znaki szesnastkowe). Następnie wygeneruj pierwszy link resetujący, po 30 sekundach wygeneruj drugi link dla tego samego konta i otwórz pierwszy (zastąpiony) link. Na koniec w **phpMyAdmin** ręcznie edytuj rekord w `admin_accounts`, ustawiając lokalnie `reset_expires_at` na czas przeszły (np. o 1 godzinę wstecz), i otwórz drugi link.
* **Wynik oczekiwany:** Link z niepoprawnym formatem kodu, link już zużyty, link zastąpiony nową prośbą oraz link z przeterminowanym `reset_expires_at` zwracają kod HTTP `400` i nie pozwalają na zmianę hasła (`password_hash` w bazie pozostaje bez zmian).
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — wszystkie cztery przypadki (błędny format kodu, link zużyty, zastąpiony oraz wygasły po ręcznej zmianie czasu w bazie) zakończyły się statusem `400 Bad Request` bez modyfikacji hasła w `admin_accounts`.

### Próba 7: Funkcje z poprzednich zajęć i przywrócenie danych

* **Kroki:** Zaloguj się do `admin/admin.php` i sprawdź edycję oraz zapis istniejącej podstrony (`POST 303` -> `GET 200` z sanityzacją `HTMLPurifier`), zweryfikuj w publicznym sklepie, że rekord `szkic` pozostaje ukryty, a katalog produktów (z sesją), 3 osadzone filmy oraz zapytania AJAX działają poprawnie. Po zakończeniu testów przywróć pierwotne hasło testowe i dane w bazie.
* **Wynik oczekiwany:** Panel CMS poprawnie zapisuje zmiany z użyciem PRG i `HTMLPurifier`, strona `szkic` nie pojawia się w menu ani pod swoim adresem, a katalog, filmy i AJAX działają bez błędów. Środowisko i dane testowe wracają do stanu wyjściowego.
* **Wynik rzeczywisty:** Zgodny z oczekiwanym — operacje zapisu w panelu, ukrywanie szkicu, katalog z zapamiętywaniem wyboru w sesji, odtwarzacze filmów oraz obsługa AJAX działały prawidłowo; po próbach przywrócono stan początkowy bazy i ustawień.