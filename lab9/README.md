# TechPunkt – Sklep i Panel CMS (v1.8 – Porządkowanie kodu)

Projekt sklepu internetowego **TechPunkt** z autorskim panelem administracyjnym CMS (`admin/admin.php`), rozbudowany w ramach **Laboratorium 9** o publiczny formularz kontaktowy (`contact.php`), moduł resetowania hasła administratora (`admin/reset_hasla.php`) oraz bezpieczną wysyłkę wiadomości e-mail przez SMTP (`PHPMailer`).

## 1. Wymagania i instalacja po sklonowaniu repozytorium

### Środowisko i lokalizacja projektu

* **XAMPP** (Apache + MySQL/MariaDB, PHP 8.x z włączonymi rozszerzeniami `pdo_mysql`, `mbstring`, `openssl`, `zip`).

* Umieść pliki projektu w katalogu **`htdocs/lab9`** (np. `D:\xampp\htdocs\lab9`), aby aplikacja była dostępna pod adresem **`http://localhost/lab9/`**.

* **Mailpit** – lokalny serwer przechwytujący pocztę SMTP do testowania formularza kontaktowego oraz linków resetowania hasła. Uruchom go w terminalu poleceniem:

  ```
  mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
  
  ```

  *(Serwer SMTP nasłuchuje wówczas na `127.0.0.1:1025`, a panel podglądu odebranych wiadomości jest dostępny w przeglądarce pod adresem `http://127.0.0.1:8025` / `http://localhost:8025`).*

### Instalacja zależności (Composer)

Po sklonowaniu repozytorium zainstaluj zależności zdefiniowane w `composer.json` i `composer.lock` (biblioteki **`ezyang/htmlpurifier`** oraz **`phpmailer/phpmailer`**):

```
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

2. W phpMyAdmin utwórz osobną bazę `moja_strona_lab9` (kodowanie `utf8mb4_polish_ci`), aby nie zmieniać bazy z poprzedniego laboratorium.

3. Wyeksportuj z poprzedniej bazy tabele `page_list` i `admin_accounts` razem z danymi, a następnie zaimportuj je do `moja_strona_lab9`. Dzięki temu zachowasz strony i konto administratora. Jeśli nie masz tych tabel, zaimportuj `sql/seed.sql` oraz `sql/08_admin.sql` i utwórz testowe konto administratora zgodnie z dalszą instrukcją.

### Utworzenie kont MySQL z zasadą najmniejszych uprawnień oraz konta administratora

W zakładce **SQL** w phpMyAdmin wykonaj poniższe polecenia (podstawiając własne, silne hasła w miejsce znaczników `<...>`):

```
-- 1. Konto publiczne (tylko odczyt podstron dla sklepu)
CREATE USER 'local_usr'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ODCZYTU>';
GRANT SELECT ON moja_strona_lab9.page_list TO 'local_usr'@'localhost';

-- 2. Konto panelu administratora (operacje CRUD na page_list)
CREATE USER 'cms_admin'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ADMINA_BAZY>';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona_lab9.page_list TO 'cms_admin'@'localhost';

-- 3. Konto modułu autoryzacji / resetu hasła (wyłącznie SELECT i UPDATE na admin_accounts)
CREATE USER 'cms_auth'@'localhost' IDENTIFIED BY '<SILNE_HASLO_AUTH_BAZY>';
GRANT SELECT, UPDATE ON moja_strona_lab9.admin_accounts TO 'cms_auth'@'localhost';

FLUSH PRIVILEGES;

```

Następnie dodaj lokalnie jedno konto administratora w tabeli `admin_accounts` (ponieważ `cms_auth` nie ma prawa `INSERT`, rekord zakłada się jednorazowo z poziomu konta administracyjnego bazy w phpMyAdmin). Wygeneruj najpierw bezpieczny skrót hasła w PHP:

```
php -r "echo password_hash('<TWOJE_SILNE_HASLO_ADMINA>', PASSWORD_DEFAULT) . PHP_EOL;"

```

Wstaw rekord administratora do tabeli `admin_accounts`:

```
INSERT INTO admin_accounts (login, email, password_hash, session_version)
VALUES ('admin', 'admin@techpunkt.local', '<WYGENEROWANY_HASH_HASLA>', 1);

```

### Pliki konfiguracyjne i podział połączeń PDO

Pliki konfiguracyjne z danymi wrażliwymi (`cfg.php`, `cfg_mail.php`, `admin/cfg_admin.php`, `admin/cfg_auth.php`) są wykluczone z repozytorium Git za pomocą pliku **`.gitignore`**, dzięki czemu lokalne hasła i ustawienia nie trafiają do commitów. Utwórz je lokalnie na podstawie szablonów `.example.php`:

1. Skopiuj `cfg.example.php` jako **`cfg.php`** (konto `local_usr`) – tworzy obiekt **`$pdo`**, który służy wyłącznie do **odczytu opublikowanych podstron** w publicznej części sklepu (`index.php`, `showpage.php`).

2. Skopiuj `admin/cfg_admin.example.php` jako **`admin/cfg_admin.php`** (konto `cms_admin`) – tworzy obiekt **`$pdo`**, który odpowiada za **zapis, edycję i usuwanie podstron** (`INSERT`, `UPDATE`, `DELETE` na `page_list`) w panelu `admin/admin.php`.

3. Skopiuj `admin/cfg_auth.example.php` jako **`admin/cfg_auth.php`** (konto `cms_auth`) – tworzy obiekt **`$pdoAuth`**, który obsługuje **konto administratora, weryfikację logowania, kontrolę `session_version` oraz proces resetowania hasła** w tabeli `admin_accounts`.

4. Skopiuj `cfg_mail.example.php` jako **`cfg_mail.php`** i uzupełnij parametry serwera SMTP (dla Mailpit: host `127.0.0.1`, port `1025`, adres nadawcy i odbiorcy) oraz ustaw **`base_url` na `http://localhost/lab9`** (aby linki generowane w wiadomościach resetu hasła wskazywały właściwy katalog projektu `lab9`).

## 3. Działanie i przepływ żądań `POST`

### Zapis, usuwanie podstron oraz kontrola `session_version` w `admin/admin.php`

```
POST (operacje zapisu i usuwania w admin.php)
1. Sprawdź token CSRF (hash_equals)                   -> brak/niezgodny: 403
2. Sprawdź, czy akcja znajduje się na białej liście    -> nieznana akcja: 400
   (jeśli akcja == 'zaloguj': weryfikuj login/hasło przez $pdoAuth,
    zapisz w sesji aktualne session_version, regeneruj ID sesji -> 303 lub 400)
3. SPRAWDŹ UPRAWNIENIA (czyZalogowany + zgodność session_version z bazą) -> brak/nieaktualna: 403
   (jeśli akcja == 'wyloguj': usuń flagę admina, regeneruj ID sesji -> 303)
4. Zwaliduj dane wejściowe (id, tytuł, alias, status)  -> błędny format/zakres: 400
5. Oczyść HTML przez HTMLPurifier i sprawdź rozmiar    -> pusta lub >60 000 B: 400
6. Sprawdź warunki biznesowe i wykonaj PDO ($pdo -> prepare/execute):
  - brak rekordu o podanym id (edycja/usuwanie)       -> 404
  - próba usunięcia lub wyłączenia strony 'glowna'    -> 409
  - próba dodania istniejącego aliasu (SQLSTATE 1062) -> 409
  - nieoczekiwany błąd połączenia/bazy PDO            -> 500 (szczegóły tylko w error_log)
7. Sukces: przekierowanie PRG (Location: admin.php?..., 303) + exit

```

### Formularz kontaktowy (`contact.php`), limit `429` i awaria SMTP `503`

* Walidacja kontaktu jest wydzielona do `WalidujKontakt($email, $temat, $tresc)`, która zwraca oczyszczone wartości i tablicę błędów. `WyslijMailKontakt()` odpowiada za CSRF, limit, przekazanie danych do walidatora i wysyłkę. `WyslijSmtp()` wysyła wiadomość przez PHPMailer, korzystając z konfiguracji SMTP. E-mail klienta jest przekazywany jako `Reply-To` i umieszczany również w treści wiadomości.

* **Rate Limiting (`429 Too Many Requests`):** W sesji zapisywany jest znacznik czasu ostatniej próby wysłania formularza kontaktowego. Ponowna próba wysłania w czasie krótszym niż **30 sekund** zostaje odrzucona z kodem HTTP **`429`** oraz komunikatem nakazującym odczekanie.

* **Awaria serwera SMTP (`503 Service Unavailable`):** W przypadku niedostępności serwera SMTP (np. wyłączony Mailpit lub błędny port w `cfg_mail.php`) wyjątek `PHPMailer` jest przechwytywany, szczegóły trafiają do `error_log`, a użytkownik otrzymuje status HTTP **`503`** z bezpiecznym komunikatem o tymczasowej niedostępności usługi pocztowej.

* Po poprawnej wysyłce wykonywane jest przekierowanie PRG (`303 See Other`) z komunikatem potwierdzenia.

### Reset hasła administratora (`admin/reset_hasla.php`) i unieważnianie starych sesji

* **Etap 1 (żądanie linku + limit `429`):** Mechanizm posiada niezależny od formularza kontaktowego licznik w sesji (limit **1 próba na 30 sekund**; przekroczenie zwraca HTTP **`429`**). Po weryfikacji tokenu CSRF skrypt sprawdza w `admin_accounts` (przez `$pdoAuth`), czy podany e-mail należy do konta. Niezależnie od wyniku zawsze wyświetlany jest ten sam bezpieczny komunikat: **„Jeśli adres należy do konta, sprawdź skrzynkę”** (ochrona przed enumeracją kont). Jeśli konto istnieje, generowany jest losowy token (`random_bytes`), w bazie zapisywany jest jego skrót SHA-256 (`reset_token_hash`) oraz czas wygaśnięcia (`reset_expires_at` – nadpisując ewentualny poprzedni niewykorzystany token), a link wysyłany jest przez `WyslijSmtp()`.

* **Etap 2 (ustawienie nowego hasła i `session_version`):** Samo wejście `GET` w link resetujący jedynie waliduje token i wyświetla formularz (nie zużywa tokenu). Token nieistniejący, zastąpiony nowym żądaniem, wcześniej zużyty lub wygasły zwraca kod HTTP **`400`**. Po poprawnym wysłaniu nowego hasła (`POST`) skrypt aktualizuje `password_hash`, **inkrementuje `session_version` (`session_version = session_version + 1`)**, zeruje `reset_token_hash` oraz `reset_expires_at`, a następnie regeneruje ID bieżącej sesji. Wzrost `session_version` powoduje, że wszystkie wcześniejsze aktywne sesje administratora (np. w innej przeglądarce) natychmiast tracą uprawnienia do panelu CMS, zachowując jednak zapisany w sesji wybór produktu w koszyku/katalogu sklepu.

## 4. Przepływ danych

### Odczyt opublikowanej podstrony

* **Metoda i adres:** `GET index.php?idp=filmy` (bez `idp` aplikacja używa aliasu `glowna`).

* **Dane wejściowe:** `idp` z adresu URL.

* **Sprawdzenie:** `index.php` akceptuje alias zawierający od 1 do 20 małych liter, cyfr lub łączników. Pozostałe wartości zwracają `404`.

* **Baza:** `PokazPodstrone()` w `showpage.php` wykonuje przygotowane zapytanie po aliasie i wymaga `status = 1`.

* **Wynik:** znalezioną stronę serwer zwraca z kodem `200`; brak opublikowanego rekordu daje `404`; błąd bazy daje `500`. Tekst tytułu i menu jest kodowany przez `htmlspecialchars()`. Treść CMS została oczyszczona przez HTML Purifier podczas zapisu.

### Zapis edycji w CMS

* **Metoda i adres:** `POST admin/admin.php`.

* **Dane wejściowe:** `akcja`, `csrf_admin`, `id`, `page_title`, `page_content` i `status` (edycja); podczas dodawania także `alias`.

* **Sprawdzenie:** `hash_equals()` porównuje token z sesją. `wymagajLogowania()` sprawdza flagę logowania oraz zgodność `session_version` z bazą. Następnie `odczytajId()` sprawdza identyfikator, a kod formularza sprawdza typ i długość tytułu, alias i status. `OczyscHtml()` oczyszcza treść i sprawdza jej rozmiar.

* **Baza:** wartości są przekazywane przez `prepare()` i `execute()`. Edycja zmienia wiersz wskazany przez klucz główny `id`.

* **Wynik:** sukces kończy się przekierowaniem `303`. Błędne dane zwracają `400`, brak sesji lub błędny CSRF `403`, brak strony `404`, konflikt strony głównej lub aliasu `409`, a błąd bazy `500`. Żądanie `GET` nie usuwa strony.

### Wysłanie formularza kontaktowego

* **Metoda i adres:** `POST index.php?idp=kontakt`.

* **Dane wejściowe:** `csrf_token`, `email`, `temat` i `tresc`.

* **Sprawdzenie:** `WyslijMailKontakt()` sprawdza token i limit, a następnie przekazuje `email`, `temat` i `tresc` do `WalidujKontakt()`. Funkcja walidacyjna sprawdza typy pól, poprawność e-maila oraz długości tematu i treści i zwraca dane wraz z błędami.

* **Poczta:** `WyslijSmtp()` wysyła wiadomość na adres `contact_to` z konfiguracji. Nadawca pochodzi z konfiguracji, a sprawdzony e-mail klienta jest przekazywany jako `Reply-To`. Kod umieszcza go także w treści wiadomości.

* **Wynik:** poprawna wysyłka daje przekierowanie `303`; błędne pola `400`, błędny token `403`, zbyt szybka kolejna próba `429`, a awaria SMTP `503`.

### Ustawienie nowego hasła

* **Metoda i adres:** po otwarciu linku `GET admin/reset_hasla.php?token=...` formularz wysyła `POST admin/reset_hasla.php`.

* **Dane wejściowe:** `token`, `csrf_reset`, `password` i `password_confirm`.

* **Sprawdzenie:** skrypt sprawdza format tokenu, jego skrót i termin ważności w bazie, token CSRF, minimalną długość hasła, limit 72 bajtów oraz zgodność obu haseł.

* **Baza:** jedno zapytanie `UPDATE` zapisuje nowy skrót, czyści dane resetu i zwiększa `session_version`. Warunek `WHERE` ponownie sprawdza token i jego ważność, więc zużyty token nie zmieni rekordu.

* **Wynik:** sukces daje przekierowanie `303` do panelu. Błędny lub wygasły token zwraca `400`, niezgodny CSRF `403`, a błąd bazy `500`. Samo `GET` tylko sprawdza token i pokazuje formularz. Nie zużywa go, ponieważ skanery poczty mogą automatycznie otwierać linki.

## 5. Zapytania i indeksy

1. **Odczyt strony po aliasie:** `SELECT ... FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1`. Unikalny indeks `alias` oznacza najwyżej jeden pasujący wiersz, a `LIMIT 1` dodatkowo ogranicza wynik.

2. **Lista w menu:** `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id`. Zwraca wszystkie opublikowane strony, w kolejności rosnącego `id`; nie należy dodawać tu `LIMIT`.

3. **Zapis lub usunięcie strony:** `UPDATE page_list ... WHERE id = :id` albo `DELETE FROM page_list WHERE id = :id`. `id` jest kluczem głównym, a warunek `WHERE` wybiera maksymalnie jeden rekord.

Plan odczytu strony sprawdzono w docelowej bazie **`moja_strona_lab9`**:

```
USE moja_strona_lab9;
EXPLAIN SELECT id, page_title, page_content
FROM page_list
WHERE alias = 'glowna' AND status = 1
LIMIT 1;

```

Rzeczywisty wynik MariaDB dla powyższego zapytania w `moja_strona_lab9`: `id=1, select_type=SIMPLE, table=page_list, type=const, possible_keys=alias, key=alias, key_len=82, ref=const, rows=1, Extra=puste`. `key=alias` potwierdza użycie unikalnego indeksu `alias`, a `const` oznacza wyszukiwanie po stałej unikalnej wartości zwracającej maksymalnie jeden wiersz.

## 6. Pliki, funkcje i historia zmian

### Struktura plików i odpowiedzialności

* `index.php` – publiczny widok sklepu, menu nawigacyjne i wybór podstrony po parametrze `idp`.

* `showpage.php` – odczyt pojedynczej opublikowanej strony z bazy danych (`PokazPodstrone()`).

* `lab4.php` – katalog produktów PHP z filtrowaniem po kategorii (`GET`) oraz zapisem wybranego produktu i ilości w sesji (`POST` -> PRG `303`).

* `status.php` – lekki endpoint pomocniczy odpytywany asynchronicznie (AJAX) przez skrypt front-endu.

* `includes/session.php` – wspólna konfiguracja i bezpieczne uruchamianie sesji (`secure_session_start()`).

* `includes/naglowek.php` – wspólny nagłówek dokumentu HTML i nawigacja używana w podstronach PHP (m.in. `lab4.php`).

* `includes/produkty.php` – tablica produktów (ID, nazwa, kategoria, stan magazynowy) zasilająca katalog `lab4.php`.

* `cfg.php` – połączenie PDO do odczytu stron (`local_usr`); `admin/cfg_admin.php` – PDO do zapisu stron (`cms_admin`); `admin/cfg_auth.php` – PDO do kont administratorów (`cms_auth`).

* `admin/admin.php` – panel CMS, logowanie, edycja, publikacja i usuwanie podstron.

* `contact.php` – walidacja formularza kontaktowego, obsługa próśb o reset hasła i wysyłanie poczty przez SMTP (`PHPMailer`).

* `admin/reset_hasla.php` – formularz żądania resetu oraz jednorazowa zmiana hasła administratora.

* `css/`, `js/` (`js/main.js`, `js/jquery-4.0.0.min.js`) i `img/` – style, skrypty przeglądarki i obrazy produktów. Biblioteka `jquery-4.0.0.min.js` jest skopiowana bezpośrednio do `js/`, aby nie odwoływać się do ignorowanego w Git katalogu `vendor/`.

* `composer.json`, `composer.lock` i `composer.phar` – manifest, zablokowane wersje zależności oraz opcjonalny lokalny plik Composer. W czystej kopii `composer.lock` musi pozostać w repozytorium; zależności instaluje się przez `composer install`.

* `sql/` – zrzut początkowy (`seed.sql`), schemat (`schema.sql`) i tabela administratorów (`08_admin.sql`).

### Kluczowe funkcje po porządkowaniu kodu

* `WalidujKontakt($email, $temat, $tresc)` (`contact.php`) – wydzielona funkcja walidująca typy, format e-maila oraz długość tematu i treści; zwraca oczyszczone dane oraz tablicę komunikatów błędów, oddzielając reguły walidacji od obsługi CSRF, limitu `429` i wysyłki SMTP.

* `obsluzLogowanie($pdoAuth)` (`admin/admin.php`) – wydzielona funkcja obsługująca akcję `POST` logowania administratora (walidację pól, pobranie rekordu konta, weryfikację `password_verify()`, zapisanie `session_version` i regenerację ID sesji), upraszczająca główny blok obsługi formularzy CMS.

* `wymagajLogowania($pdoAuth)` (`admin/admin.php`) – zaktualizowana sygnatura przyjmująca połączenie `$pdoAuth`, która przed operacjami chronionymi sprawdza zarówno flagę zalogowania w sesji, jak i zgodność `session_version` z aktualną wartością w bazie danych (zwraca `403` po zmianie hasła w innej sesji).

* `OczyscHtml($html)` (`admin/admin.php`) – filtruje treść HTML podstrony za pomocą `HTMLPurifier` (z zaktualizowaną rewizją definicji i `maybeGetRawHTMLDefinition()`) oraz weryfikuje limit rozmiaru treści (`60 000` bajtów).

* `odczytajId($zrodlo, $klucz)` (`admin/admin.php`) – waliduje identyfikator podstrony (`FILTER_VALIDATE_INT` z wymogiem wartości dodatniej `>= 1`), odrzucając `id=0` oraz wartości ujemne lub nienumeryczne kodem `400`.

* `WyslijSmtp(...)` (`contact.php`) oraz `PokazPodstrone($pdo, $alias)` (`showpage.php`) – uzupełnione o dokumentację PHPDoc opisującą parametry, działanie i możliwe kody/wyjątki.

### Historia zmian (wybrane commity Git)

* `7cea413` (`final`) – stan bazowy Laboratorium 9 przed porządkowaniem kodu i poprawką konfiguracji `HTMLPurifier`.

* `f8e302e` – poprawka definicji niestandardowych elementów HTML w `OczyscHtml()` (`HTML.DefinitionRev = 3`, `maybeGetRawHTMLDefinition()`), eliminująca ostrzeżenia PHP blokujące przekierowania `303` i statusy `400` podczas zapisu w CMS.

* `f527d45` – porządkowanie kodu: wydzielenie `WalidujKontakt()` w `contact.php`, `obsluzLogowanie()` w `admin/admin.php`, ujednolicenie kontroli uprawnień `wymagajLogowania($pdoAuth)` oraz uzupełnienie dokumentacji PHPDoc.

## 7. Próby i wyniki

### Lokalny automat testowy (`test.php`)

W trakcie prac wykorzystano lokalny skrypt integracyjny `test.php` (uruchamiany z linii poleceń poleceniem `D:\xampp\php\php.exe .\test.php` przy działających usługach Apache, MySQL oraz Mailpit na `127.0.0.1:8025`). Skrypt wykonuje żądania HTTP dla prób 1–5 i ma efekty uboczne w bazie testowej: tymczasowo publikuje i ukrywa stronę `id=2`, wysyła wiadomości do Mailpit oraz zmienia hasło administratora w `admin_accounts`, unieważniając wcześniejsze sesje CMS. **Skrypt testowy zawiera lokalne dane testowe (hasła), dlatego jest wykluczony z repozytorium przez `.gitignore` i nie jest publikowany w Git.**

### Zestawienie prób przed i po zmianach

Pierwsze pięć prób wykonano przed porządkowaniem kodu (stan bazowy) oraz po wprowadzeniu poprawki `HTMLPurifier` i refaktoryzacji funkcji, startując z tych samych danych w bazie `moja_strona_lab9`. Weryfikowano kody odpowiedzi HTTP w panelu **Sieć** (oraz w wynikach żądań cURL) i licznik wiadomości w **Mailpit**.

| Próba | Kroki wykonania | Oczekiwany wynik | Wynik przed zmianami | Wynik po zmianach | Przyczyna ewentualnej różnicy | 
| ----- | ----- | ----- | ----- | ----- | ----- | 
| **1. Widoki i katalog** | Otwarcie `/`, `index.php?idp=filmy`, `/css/style.css`, `/js/main.js`, `/status.php` oraz `index.php?idp=nieistnieje`. W `lab4.php`: filtrowanie (`?kategoria=ksiazki`), wybór produktu i ilości (`POST`), a następnie odświeżenie `GET`. | Widoki, zasoby i `status.php` zwracają `200`; nieznany alias daje `404`; katalog filtruje listę i po `303` -> `200` pamięta wybór w sesji. | `/`, `?idp=filmy`, `style.css`, `main.js`, `status.php`: `200`; `?idp=nieistnieje`: `404`; `lab4.php` (`GET` i filtr `ksiazki`): `200`; zapis wyboru (`POST`): `303` -> `GET`: `200` (wybór zachowany). | `/`, `?idp=filmy`, `style.css`, `main.js`, `status.php`: `200`; `?idp=nieistnieje`: `404`; `lab4.php` (`GET` i filtr `ksiazki`): `200`; zapis wyboru (`POST`): `303` -> `GET`: `200` (wybór zachowany). | Brak różnic — widoki publiczne, zasoby, AJAX oraz sesja katalogu działały poprawnie przed i po zmianach. | 
| **2. Edycja i dostęp do CMS** | Wejście gościa na `admin.php?akcja=dodaj`. Logowanie do CMS (`303`), zapis i publikacja szkicu `id=2` (`status=1`), sprawdzenie menu i `?idp=szkic`, zapis bez pola `status` (powrót do szkicu), wylogowanie (`POST`) i ponowne otwarcie `admin.php?akcja=edytuj&id=2`. | Gość i wylogowany użytkownik dostają `403` (bez formularza). Szkic przed publikacją daje `404` i nie ma go w menu; po publikacji (`303`) jest w menu i daje `200`; cofnięcie statusu przywraca `404`. | Gość i wylogowany: `403`; logowanie: `303`; formularz `id=2`: `200`; zapis edycji (`POST`): **`200` zamiast `303`** (brak przekierowania PRG i brak zapisu zmian). | Gość i wylogowany: `403` (brak formularza); logowanie: `303`; publikacja `id=2`: `303` -> `?idp=szkic`: `200` (widoczny w menu); zapis bez `status`: `303` -> `?idp=szkic`: `404`; wylogowanie: `303`. | Błąd stanu bazowego: nieaktualna rewizja definicji `HTMLPurifier` generowała ostrzeżenia PHP wypisywane na wyjście przed nagłówkami HTTP, co uniemożliwiało wysłanie nagłówka `Location` z kodem `303`. | 
| **3. Kontakt i poczta** | Wysłanie błędnych danych w `index.php?idp=kontakt`, następnie poprawnego zgłoszenia (`POST`), przejście na adres z `Location` i ponowne odświeżenie `GET` z kontrolą licznika w Mailpit. Zatrzymanie Mailpit, wysłanie zgłoszenia po upływie limitu 30 s i ponowne uruchomienie Mailpit. | Błędne dane: `400`. Poprawne zgłoszenie: `303` i wzrost licznika Mailpit o `1`. Odświeżenia `GET` (`200`) nie ponawiają wysyłki. Przy wyłączonym Mailpit po upływie limitu: `503`. | Błędne dane: `400`; poprawne zgłoszenie: `303` (Mailpit: `10 -> 11`, `+1` wiadomość); odświeżenia `GET`: `200` (Mailpit: `11 -> 11`); po zatrzymaniu Mailpit i odczekaniu 30 s: `503` (brak nowej wiadomości). | Błędne dane: `400`; poprawne zgłoszenie: `303` (Mailpit: `12 -> 13`, `+1` wiadomość); odświeżenia `GET`: `200` (Mailpit: `13 -> 13`); po zatrzymaniu Mailpit i odczekaniu 30 s: `503` (brak nowej wiadomości). | Brak różnic — wydzielenie funkcji `WalidujKontakt()` zachowało identyczne kody odpowiedzi, brak duplikacji przy PRG oraz obsługę awarii SMTP (`503`). | 
| **4. Reset hasła i sesja** | Profil A: logowanie do CMS i zapis wyboru w `lab4.php`. Profil B: żądanie resetu w `admin/reset_hasla.php` (`303`), dwukrotne `GET` na link z Mailpit, zmiana hasła (`POST` -> `303`), ponowne `GET` zużytego linku oraz odświeżenie panelu CMS i `lab4.php` w profilu A. | Dwukrotne `GET` linku daje `200` (nie zużywa tokenu). Zmiana hasła daje `303`, zużyty link zwraca `400`, nowe hasło loguje (`303`). W profilu A panel CMS zwraca `403`, a wybór w `lab4.php` zostaje. | Żądanie resetu: `303` (Mailpit: `11 -> 12`, `+1`); `GET` linku: `200` i `200`; zmiana hasła: `303`; ponowny `GET` linku: `400`; profil A na CMS: `403`; profil A na `lab4.php`: `200` (wybór zachowany). | Żądanie resetu: `303` (Mailpit: `13 -> 14`, `+1`); `GET` linku: `200` i `200`; zmiana hasła: `303`; ponowny `GET` linku: `400`; profil A na CMS: `403`; profil A na `lab4.php`: `200` (wybór zachowany). | Brak różnic — inkrementacja `session_version` przy resecie hasła unieważnia dostęp do CMS w starych sesjach bez czyszczenia danych koszyka w `$_SESSION`. | 
| **5. Błąd danych przy edycji** | W zalogowanym panelu otwarcie `admin.php?akcja=edytuj&id=0` (`GET`) oraz próba zapisu formularza z `id=0` (`POST`). Porównanie tytułu i treści istniejących rekordów w bazie przed i po próbie. | Otwarcie edycji (`GET`) i zapis (`POST`) z `id=0` zwracają `400`. Treści w bazie pozostają bez zmian. | `GET` z `id=0`: `400`; próba zapisu (`POST`) z `id=0`: **`200` zamiast `400`** (brak zmiany w bazie, ale błędny kod odpowiedzi HTTP). | `GET` z `id=0`: `400`; próba zapisu (`POST`) z `id=0`: `400`; tytuł i treść rekordów w bazie przed i po próbie identyczne. | Błąd stanu bazowego: wcześniejsze ostrzeżenia `HTMLPurifier` wysyłały treść przed wywołaniem `http_response_code(400)`, przez co PHP nie mógł już zmienić domyślnego kodu statusu `200`. | 
| **6. Start z czystej kopii** | Sklonowanie repozytorium (`git clone`) do nowego katalogu `D:\xampp\htdocs\lab9_czysta`, uruchomienie `composer install`, skopiowanie plików `*.example.php` do `cfg.php`, `cfg_mail.php`, `admin/cfg_admin.php` i `admin/cfg_auth.php` (z ustawieniem `base_url = http://localhost/lab9_czysta` i danymi połączenia do bazy `moja_strona_lab9`), uruchomienie Mailpit oraz test widoków, logowania i formularza kontaktowego. | Instalacja zależności kończy się sukcesem, baza i konta działają, a widoki sklepu, logowanie do CMS oraz wysyłka e-maili działają z czystej kopii. | — *(próba dotyczy finalnej wersji repozytorium po uporządkowaniu plików i szablonów)* | `composer install` zainstalował `ezyang/htmlpurifier` oraz `phpmailer/phpmailer` bez błędów; strona główna (`/`), `lab4.php` i panel `admin/admin.php` zwróciły `200`, logowanie do CMS zwróciło `303` -> `200`, a wysyłka formularza kontaktowego zwróciła `303` -> `200` (z poprawnym limitem `429` przy zbyt szybkiej próbie) i dostarczeniem wiadomości do Mailpit. | Szablony `*.example.php`, pliki `sql/` oraz zablokowane wersje w `composer.lock` umożliwiają pełne odtworzenie aplikacji bez ręcznych poprawek w kodzie. | 
