# TechPunkt – Laboratorium 6 (PHP i baza danych w prostym CMS – v1.5)

Projekt sklepu internetowego **TechPunkt** (`v1.5`) zrealizowany w oparciu o wzorzec Front Controller (`index.php`), warstwę odczytu treści podstron z bazy danych MySQL/MariaDB (`moja_strona`) za pomocą rozszerzenia **PDO**, szkielet panelu administracyjnego (`admin/admin.php`) oraz katalog produktów z obsługą formularzy i sesji (`lab4.php`).

## Wymagania i instrukcja odtworzenia środowiska

1. Skopiuj katalog projektu `lab6` do folderu `htdocs/lab6` w środowisku XAMPP.
2. Uruchom usługi **Apache** oraz **MySQL** w panelu sterowania XAMPP.
3. Utwórz bazę danych `moja_strona` w **phpMyAdmin** (kodowanie `utf8mb4_polish_ci`).
4. **Wybierz (kliknij) utworzoną bazę `moja_strona`** w drzewie po lewej stronie w phpMyAdmin (pliki SQL nie zawierają instrukcji `CREATE DATABASE` ani `USE`), a następnie w zakładce *Import* wczytaj w kolejności:
   * najpierw strukturę tabeli z pliku `sql/schema.sql`,
   * następnie początkowe rekordy podstron z pliku `sql/seed.sql`.
5. Utwórz lokalnego użytkownika bazy danych o ograniczonych uprawnieniach (**wyłącznie prawo `SELECT`** do tabeli `moja_strona.page_list`, np. `local_usr` z własnym, silnym hasłem):
   ```sql
   CREATE USER 'local_usr'@'localhost' IDENTIFIED BY 'TWOJE_SILNE_HASLO';
   GRANT SELECT ON `moja_strona`.`page_list` TO 'local_usr'@'localhost';
   ```
6. Skopiuj plik szablonu `cfg.example.php` jako `cfg.php` i uzupełnij w nim dane dostępowe do bazy danych (`$username`, `$password`). Plik `cfg.php` znajduje się w `.gitignore` i nie trafia do repozytorium Git.
7. Otwórz projekt w przeglądarce pod wybranym adresem:
   * Strona główna: `http://localhost/lab6/index.php` (lub `http://localhost/lab6/index.php?idp=glowna`)
   * Kontakt: `http://localhost/lab6/index.php?idp=kontakt`
   * Szczegóły produktu: `http://localhost/lab6/index.php?idp=produkt`
   * Filmy (wideorecenzje): `http://localhost/lab6/index.php?idp=filmy`
   * Katalog produktów PHP (sesja): `http://localhost/lab6/lab4.php`
   * Szkielet panelu CMS: `http://localhost/lab6/admin/admin.php`

## Struktura projektu

* `index.php` – główny szablon i Front Controller aplikacji. Waliduje parametr `$_GET['idp']`, nawiązuje połączenie przez `cfg.php`, pobiera aktywne pozycje menu (`status = 1`) oraz treść bieżącej podstrony przez `PokazPodstrone()`, a także obsługuje kody błędów `HTTP 404` oraz `HTTP 500`.
* `cfg.php` / `cfg.example.php` – konfiguracja połączenia z bazą danych przez **PDO** (`mysql:host=...;port=3306;dbname=moja_strona;charset=utf8mb4`) z włączonym trybem wyjątków (`PDO::ERRMODE_EXCEPTION`), pobieraniem asocjacyjnym (`PDO::FETCH_ASSOC`) oraz wyłączoną emulacją zapytań przygotowanych (`PDO::ATTR_EMULATE_PREPARES => false`).
* `showpage.php` – funkcja `PokazPodstrone(PDO $pdo, string $alias): ?array`, pobierająca pojedynczy opublikowany rekord z tabeli `page_list` przy użyciu zapytania przygotowanego (`prepare` / `execute`) bez generowania kodu HTML.
* `admin/admin.php` – szkielet panelu administracyjnego CMS z nagłówkiem i odnośnikiem powrotnym do strony głównej.
* `sql/schema.sql` – zrzut SQL zawierający wyłącznie strukturę tabeli `page_list`.
* `sql/seed.sql` – zrzut SQL zawierający wyłącznie zapytania `INSERT` z początkowymi podstronami (`glowna`, `szkic` ze statusem `0`, `kontakt`, `produkt`, `filmy`).
* `lab4.php` – katalog produktów z filtrowaniem `GET`, zapisem `POST` (wzorzec PRG) i obsługą sesji `$_SESSION`.
* `includes/produkty.php` oraz `includes/naglowek.php` – tablica produktów i nagłówek współdzielony wykorzystywane przez `lab4.php`.
* `status.php` – endpoint zwracający odpowiedź `PHP działa` dla asynchronicznego żądania AJAX ze strony głównej.
* `css/style.css`, `js/main.js`, `js/lab3.js`, `vendor/jquery-4.0.0.min.js`, `img/` – arkusze stylów, skrypty klienckie oraz zasoby graficzne.

## Bezpieczeństwo i założenia architektoniczne

* Treść podstron pobrana z bazy (`$tresc_strony`) jest wypisywana w szablonie bez użycia `htmlspecialchars()`, ponieważ pochodzi wyłącznie z własnego, zaufanego kodu HTML wprowadzonego przez administratora (treść pochodząca z publicznych formularzy wymagałaby uprzedniego oczyszczenia z niebezpiecznych znaczników i atrybutów).
* Plik `cfg.php` zawierający lokalne poświadczenia dostępowe do bazy danych jest dodany do `.gitignore`, dzięki czemu nie trafia do historii repozytorium Git.
* Widok `admin/admin.php` jest w obecnej wersji publicznie dostępny jako szkielet – mechanizm logowania i uwierzytelniania administratora zostanie wdrożony w kolejnej części projektu.
* **Zachowanie menu przy błędzie 404 (świadoma decyzja projektowa):** w przypadku niepoprawnego formatu parametru `idp` (np. tablica, niedozwolone znaki, próba wstrzyknięcia SQL lub znak nowej linii) nawigacja w `<nav>` nie zawiera pozycji z bazy (`$menu` pozostaje puste), ponieważ połączenie z bazą danych celowo nie jest nawiązywane. Natomiast dla poprawnego formatu aliasu, który nie istnieje w bazie lub ma status szkicu (`status = 0`), połączenie z bazą jest realizowane i menu podstron wyświetla się normalnie obok komunikatu 404.

## Schemat bazy danych (`moja_strona.page_list`)

Tabela `page_list` przechowuje treści i metadane podstron:

| Kolumna | Typ i ograniczenia | Przeznaczenie |
| :--- | :--- | :--- |
| `id` | `INT(10) UNSIGNED`, `PRIMARY KEY`, `AUTO_INCREMENT`, `NOT NULL` | Trwały, niezmienny identyfikator rekordu. |
| `alias` | `VARCHAR(20)`, `UNIQUE`, `NOT NULL` | Unikalny identyfikator z adresu URL (np. `glowna`, `filmy`), format 1–20 znaków (`a-z`, `0-9`, `-`). |
| `page_title` | `VARCHAR(255)`, `NOT NULL` | Tytuł strony w znaczniku `<title>` oraz etykieta linku w nawigacji. |
| `page_content` | `TEXT`, `NOT NULL` | Fragment kodu HTML renderowany wewnątrz `<main>`. |
| `status` | `TINYINT(3) UNSIGNED`, `DEFAULT 1`, `NOT NULL` | Flaga publikacji: `1` oznacza stronę opublikowaną, `0` oznacza ukryty szkic. |

## Pseudokod (opis działania)

1. Ustaw stan początkowy: brak błędu (`0`), pusta lista pozycji menu oraz domyślny tytuł strony błędu.
2. Odczytaj parametr `idp` z adresu URL:
   * jeśli parametr nie występuje lub jest pusty – przyjmij domyślny alias `glowna`,
   * jeśli jest tekstem o długości 1–20 znaków złożonym wyłącznie z małych liter `a-z`, cyfr i łączników (bez znaków nowej linii na końcu) – zaakceptuj podany alias,
   * w każdym innym przypadku (np. tablica, ścieżka pliku, apostrof, znak nowej linii) – oznacz błąd `404`, ustaw kod odpowiedzi `HTTP 404` i nie nawiązuj połączenia z bazą.
3. Jeśli walidacja zakończyła się powodzeniem, spróbuj połączyć się z bazą danych:
   * pobierz z tabeli podstron listę wszystkich opublikowanych rekordów (`status = 1`), posortowaną rosnąco po `id`, aby zbudować menu,
   * wykonaj sparametryzowane zapytanie pobierające pojedynczy opublikowany rekord o zadanym aliasie,
   * jeśli rekord istnieje – przypisz jego tytuł oraz treść HTML do szablonu,
   * jeśli rekord nie istnieje lub jest szkicem (`status = 0`) – oznacz błąd `404` i ustaw kod `HTTP 404` (zachowując pobrane wcześniej menu).
4. W przypadku wyjątku połączenia lub błędu zapytania po stronie bazy:
   * zapisz szczegóły techniczne wyłącznie w lokalnym logu serwera,
   * wyczyść dane widoku, oznacz błąd `500` i ustaw kod odpowiedzi `HTTP 500`.
5. Wyrenderuj wspólny szablon HTML (bezpiecznie kodując tytuł i etykiety menu oraz oznaczając bieżącą pozycję w nawigacji), a w sekcji głównej wyświetl treść podstrony albo odpowiedni komunikat błędu (`404` lub ogólny komunikat `500` bez szczegółów technicznych) z linkiem powrotu.

## Wyniki prób testowych (Panel Network przeglądarki)

**1. Odczyt i aktualizacja treści (`GET 200`)**
* **Kroki:** Otwarto `http://localhost/lab6/index.php` oraz `http://localhost/lab6/index.php?idp=`, a następnie zmodyfikowano fragment opisu w kolumnie `page_content` dla rekordu `glowna` bezpośrednio w phpMyAdmin i odświeżono stronę.
* **Oczekiwany wynik:** Oba adresy otwierają stronę główną ze statusem `HTTP 200`, a zmiana zapisana w bazie jest widoczna od razu po odświeżeniu bez modyfikacji plików PHP i HTML.
* **Rzeczywisty wynik:** Oba adresy zwróciły `GET 200`, a zmodyfikowany tekst pojawił się na stronie po odświeżeniu bez edycji plików źródłowych.

**2. Nowa strona i automatyczne menu (`GET 200`)**
* **Kroki:** Dodano w phpMyAdmin nowy rekord do `page_list` z unikalnym aliasem (np. `o-nas`), tytułem i `status = 1`, odświeżono stronę główną i kliknięto nowy odnośnik w menu (po teście usunięto rekord testowy).
* **Oczekiwany wynik:** Link pojawia się automatycznie w nawigacji, otwiera nową podstronę bez zmian w kodzie PHP, a aktywny link otrzymuje atrybut `aria-current="page"`.
* **Rzeczywisty wynik:** Nowy link wyrenderował się w menu, otworzył treść z bazy ze statusem `GET 200` i został oznaczony atrybutem `aria-current="page"`.

**3. Szkic, zmiana statusu publikacji i unikalność aliasu (`GET 404` -> `GET 200`)**
* **Kroki:** Sprawdzono obecność rekordu `szkic` (`status = 0`) w menu oraz wywołano bezpośrednio `index.php?idp=szkic`. Następnie zmieniono jego `status` na `1` i odświeżono stronę (po teście przywrócono `status = 0`). Dodatkowo podjęto próbę wstawienia w phpMyAdmin drugiego rekordu z istniejącym aliasem `glowna`.
* **Oczekiwany wynik:** Rekord ze statusem `0` nie jest widoczny w menu, a bezpośrednie wejście zwraca `HTTP 404` (z widocznym menu pozostałych stron). Po zmianie statusu na `1` strona pojawia się w menu i otwiera się z `HTTP 200`. Próba dodania zduplikowanego aliasu zostaje odrzucona przez bazę danych.
* **Rzeczywisty wynik:** Dla `status = 0` zwrócono `GET 404`, po zmianie na `1` uzyskano `GET 200` i obecność w menu. Próba dodania drugiego rekordu z aliasem `glowna` została odrzucona przez bazę komunikatem:
  `#1062 - Duplicate entry 'glowna' for key 'alias'`

**4. Błędne dane w adresie URL (`GET 404`)**
* **Kroki:** Wywołano kolejno w pasku adresu:
  * próby z niepoprawnym formatem parametru: `index.php?idp[]=filmy`, `index.php?idp=../cfg.php`, `index.php?idp=' OR 1=1--` oraz `index.php?idp=filmy%0A` (weryfikacja zakotwiczenia `\z` w wyrażeniu regularnym przeciwko znakowi nowej linii na końcu ciągu),
  * próbę z poprawnym formatem, lecz nieistniejącym aliasem: `index.php?idp=nieznana`.
* **Oczekiwany wynik:**
  * Dla `[]`, `../cfg.php`, `' OR 1=1--` oraz `filmy%0A` walidacja wyrażeniem regularnym odrzuca żądanie na starcie bez nawiązywania połączenia i wykonywania zapytań SQL – zwracany jest status `HTTP 404` bez ostrzeżeń PHP (menu z bazy jest puste).
  * Dla `nieznana` format jest poprawny, więc zapytanie przygotowane do bazy się wykonuje, funkcja `PokazPodstrone()` zwraca `null` i kontroler ustawia status `HTTP 404` (z widocznym menu pozostałych stron).
* **Rzeczywisty wynik:** Wszystkie pięć wywołań zwróciło status `GET 404` oraz komunikat błędu bez ostrzeżeń PHP; dla `filmy%0A` kotwica `\z` odrzuciła znak nowej linii na końcu ciągu, a dla `nieznana` wyrenderowało się menu obok komunikatu 404.

**5. Weryfikacja ograniczonych uprawnień użytkownika `local_usr` (MySQL/MariaDB)**
* **Kroki:** Zalogowano się w phpMyAdmin na konto lokalnego użytkownika aplikacji (`local_usr`) i wykonano kolejno zapytania `SELECT`, `INSERT`, `UPDATE` oraz `DELETE` na tabeli `moja_strona.page_list`.
* **Oczekiwany wynik:** Zapytanie `SELECT` wykonuje się poprawnie, natomiast wszystkie próby modyfikacji lub usunięcia danych (`INSERT`, `UPDATE`, `DELETE`) zostają odrzucone przez serwer bazy danych komunikatem braku uprawnień.
* **Rzeczywisty wynik:** Zapytanie `SELECT` zwróciło rekordy z tabeli, natomiast próby modyfikacji i usunięcia danych zostały odrzucone przez bazę komunikatami braku uprawnień:
  * dla `INSERT`: ``#1142 - INSERT command denied to user 'local_usr'@'localhost' for table `moja_strona`.`page_list` ``
  * dla `UPDATE`: ``#1142 - UPDATE command denied to user 'local_usr'@'localhost' for table `moja_strona`.`page_list` ``
  * dla `DELETE`: ``#1142 - DELETE command denied to user 'local_usr'@'localhost' for table `moja_strona`.`page_list` ``

**6. Symulacja awarii bazy danych (`GET 500`)**
* **Kroki:** W pliku `cfg.php` tymczasowo zmieniono numer portu bazy danych z `3306` na nieaktywny `3307`, odświeżono `index.php`, sprawdzono odpowiedź w panelu Network oraz wpis w pliku logu błędów serwera, po czym przywrócono port `3306`.
* **Oczekiwany wynik:** Strona zwraca kod `HTTP 500` oraz ogólny komunikat błędu bez ujawniania danych dostępowych, zapytań SQL ani ścieżek plików, natomiast pełny komunikat wyjątku trafia do lokalnego logu serwera.
* **Rzeczywisty wynik:** Przeglądarka otrzymała status `GET 500` i ogólny komunikat błędu bez wycieku danych technicznych, a w lokalnym pliku logu `xampp/apache/logs/error.log` zapisał się wpis (Apache zapisuje znaki UTF-8 w logu błędów jako sekwencje szesnastkowe `\x..`, np. `\xc5\x82` odpowiada literze „ł”):
  ```text
  [php:notice] [client 127.0.0.1:55049] B\xc5\x82\xc4\x85d PDO [2002]: SQLSTATE[HY000] [2002] Nie mo\xc5\xbcna nawi\xc4\x85za\xc4\x87 po\xc5\x82\xc4\x85czenia, poniewa\xc5\xbc komputer docelowy aktywnie go odmawia
  ```

**7. Funkcje aplikacji po migracji (`GET 200`, `POST 303` -> `GET 200`)**
* **Kroki:** Zweryfikowano działanie arkusza stylów, obrazów, animacji jQuery, przycisku AJAX *„Sprawdź serwer”* (`status.php`), odtwarzaczy YouTube na podstronie `filmy` oraz filtrowania i zapisu wyboru w `lab4.php` wraz z nawigacją pomiędzy podstronami.
* **Oczekiwany wynik:** Wszystkie zasoby i skrypty działają poprawnie (`GET 200`), żądanie AJAX zwraca `PHP działa`, a formularz w `lab4.php` wykonuje przekierowanie `POST 303` -> `GET 200` i utrzymuje stan sesji `$_SESSION['ostatni_wybor']`.
* **Rzeczywisty wynik:** Style, obrazy, animacje, żądanie AJAX oraz 3 filmy działają poprawnie, a zapis w katalogu wykonuje `POST 303` -> `GET 200` i zachowuje wybrany produkt po przejściu między podstronami.

**8. Odtworzenie środowiska na pustej bazie testowej (`GET 200`)**
* **Kroki:**
  1. Utworzono czystą bazę testową (`moja_strona_test`) z kodowaniem `utf8mb4_polish_ci`, wybrano ją w phpMyAdmin i zaimportowano kolejno `sql/schema.sql` oraz `sql/seed.sql`.
  2. Ponieważ użytkownik `local_usr` posiada uprawnienie `SELECT` wyłącznie do tabeli `moja_strona.page_list`, przed zmianą nazwy bazy w `cfg.php` nadano mu tymczasowo uprawnienie `GRANT SELECT ON moja_strona_test.page_list TO 'local_usr'@'localhost';`.
  3. Zmieniono tymczasowo `$database` w `cfg.php` na nazwę bazy testowej, sprawdzono wyświetlanie wszystkich podstron oraz polskich znaków diakrytycznych, a po teście przywrócono konfigurację `moja_strona` i cofnięto tymczasowe uprawnienie (`REVOKE`).
* **Oczekiwany wynik:** Po imporcie struktury i danych oraz nadaniu prawa `SELECT` do `moja_strona_test.page_list` aplikacja łączy się z nową bazą i uruchamia wszystkie podstrony ze statusem `GET 200`, poprawnie wyświetlając polskie znaki.
* **Rzeczywisty wynik:** Import przebiegł bez błędów, a po nadaniu uprawnienia `SELECT` do tabeli w bazie testowej wszystkie podstrony uruchomiły się ze statusem `GET 200` i poprawnym kodowaniem polskich znaków.

## Odpowiedzi na pytania kontrolne

* **Jaka jest różnica między kolumnami `id` i `alias`?**
  Kolumna `id` jest trwałym, automatycznie inkrementowanym kluczem głównym (`PRIMARY KEY`), który jednoznacznie identyfikuje rekord na poziomie bazy danych niezależnie od zmian treści czy adresu. Kolumna `alias` to czytelny identyfikator tekstowy wykorzystywany w adresie URL (`?idp=...`). Ponieważ zmiana aliasu psuje istniejące linki (np. odnośniki takie jak `index.php?idp=produkt` umieszczone na stronie głównej), relacje w bazie danych oraz trwałe odwołania w panelu administracyjnym opierają się na niezmiennym `id`.
* **Jaką rolę pełni parametr SQL (`:alias`) w zapytaniu przygotowanym?**
  Przekazanie wartości przez parametr w `prepare()` i `execute()` oddziela strukturę zapytania SQL od danych przesyłanych przez użytkownika, dzięki czemu silnik bazy traktuje wartość wyłącznie jako literał tekstowy. Chroni to aplikację przed atakiem *SQL Injection*.
* **Czym różnią się statusy odpowiedzi `HTTP 404` i `HTTP 500` w tej aplikacji?**
  Status `404 Not Found` oznacza błąd po stronie żądania klienta (niepoprawny format parametru `idp`, brak rekordu o podanym aliasie lub odwołanie do nieopublikowanego szkicu ze statusem `0`). Status `500 Internal Server Error` informuje o wewnętrznej awarii po stronie serwera (np. brak połączenia z bazą danych, brak uprawnień użytkownika bazy lub błąd wykonania zapytania SQL).