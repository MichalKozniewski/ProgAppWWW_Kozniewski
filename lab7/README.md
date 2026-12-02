# TechPunkt – Sklep i Panel CMS (v1.6)

Projekt sklepu internetowego **TechPunkt** rozbudowany o panel administracyjny CMS (`admin/admin.php`) umożliwiający zarządzanie podstronami w bazie danych MySQL (`moja_strona.page_list`).

---

## 1. Wymagania i instalacja po sklonowaniu repozytorium

### Środowisko
- XAMPP (Apache + MySQL/MariaDB, PHP 8.x z włączonymi rozszerzeniami `pdo_mysql`, `mbstring`, `openssl`, `zip`).

### Instalacja zależności (Composer)
Po sklonowaniu repozytorium zainstaluj zależności zdefiniowane w `composer.json` i `composer.lock` (bibliotekę `ezyang/htmlpurifier`):

```bash
composer install
```

*(Jeśli Composer nie jest zainstalowany globalnie w systemie, w katalogu głównym projektu uruchom `php composer.phar install` lub `D:\xampp\php\php.exe composer.phar install`).*

---

## 2. Odtworzenie bazy danych, kont MySQL i konfiguracji

### Import schematu i danych `page_list`
W repozytorium znajdują się dwa pliki SQL wyeksportowane z phpMyAdmin:
- **`seed.sql`** – kompletny zrzut zawierający strukturę tabeli `page_list` (z indeksem `UNIQUE` na kolumnie `alias`) oraz początkowe rekordy podstron (`glowna`, `szkic`, `kontakt`, `produkt`, `filmy`).
- **`schema.sql`** – służy wyłącznie do utworzenia samej pustej struktury tabeli `page_list` bez danych.

Aby odtworzyć bazę:
1. Uruchom usługi **Apache** oraz **MySQL** w panelu sterowania XAMPP.
2. Otwórz phpMyAdmin (`http://localhost/phpmyadmin`), utwórz pustą bazę danych `moja_strona` (kodowanie `utf8mb4_polish_ci`) i zaimportuj do niej **tylko jeden** wybrany plik — docelowo **`seed.sql`**. *(Nie importuj obu plików po kolei do tej samej bazy, ponieważ oba zawierają instrukcję `CREATE TABLE page_list` i drugi import zakończy się błędem `Table 'page_list' already exists`).*

### Utworzenie kont MySQL z zasadą najmniejszych uprawnień
W zakładce **SQL** w phpMyAdmin wykonaj poniższe polecenia (podstawiając własne, silne hasła w miejsce znaczników `<...>`), aby utworzyć oddzielne konto do odczytu publicznego oraz konto dla panelu administratora:

```sql
-- 1. Konto publiczne (tylko odczyt dla sklepu)
CREATE USER 'techpunkt_read'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ODCZYTU>';
GRANT SELECT ON moja_strona.page_list TO 'techpunkt_read'@'localhost';

-- 2. Konto panelu administratora (wyłącznie operacje CRUD na tabeli page_list)
CREATE USER 'techpunkt_admin'@'localhost' IDENTIFIED BY '<SILNE_HASLO_ADMINA_BAZY>';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona.page_list TO 'techpunkt_admin'@'localhost';

FLUSH PRIVILEGES;
```

### Pliki konfiguracyjne i hasło administratora
Pliki `cfg.php` oraz `admin/cfg_admin.php` są wykluczone z repozytorium Git (`.gitignore`). Utwórz je na podstawie szablonów:

1. Skopiuj `cfg.example.php` jako **`cfg.php`** i wpisz dane konta `techpunkt_read`.
2. Wygeneruj skrót hasła administratora panelu CMS w terminalu PHP:
   ```bash
   php -r "echo password_hash('<TWOJE_SILNE_HASLO_ADMINA>', PASSWORD_DEFAULT) . PHP_EOL;"
   ```
3. Skopiuj `admin/cfg_admin.example.php` jako **`admin/cfg_admin.php`**, uzupełnij dane połączenia konta `techpunkt_admin`, login administratora (`$admin_login`) oraz wygenerowany wyżej skrót hasła (`$admin_password_hash`).

---

## 3. Przepływ żądania zapisu `POST` w `admin/admin.php` (pseudokod)

Poniższy schemat przedstawia kolejność weryfikacji bezpieczeństwa i walidacji podczas obsługi operacji modyfikacji danych (`dodaj`, `zapisz`, `usun`) w `admin/admin.php`:

```text
POST (operacje zapisu i usuwania w admin.php)
1. Sprawdź token CSRF (hash_equals)                   -> brak/niezgodny: 403
2. Sprawdź, czy akcja znajduje się na białej liście    -> nieznana akcja: 400
   (jeśli akcja == 'zaloguj': weryfikuj login/hasło, regeneruj ID sesji -> 303 lub 400)
3. SPRAWDŹ UPRAWNIENIA (czyZalogowany / admin_zalogowany) -> brak sesji admina: 403  <-- tu serwer sprawdza uprawnienia
   (jeśli akcja == 'wyloguj': usuń flagę admina, regeneruj ID sesji -> 303)
4. Zwaliduj dane wejściowe (id, tytuł, alias, status)  -> błędny format/zakres: 400
5. Oczyść HTML przez HTMLPurifier i sprawdź rozmiar    -> pusta lub >60 000 B: 400
6. Sprawdź warunki biznesowe i wykonaj PDO (prepare/execute):
   - brak rekordu o podanym id (edycja/usuwanie)       -> 404
   - próba usunięcia lub wyłączenia strony 'glowna'    -> 409
   - próba dodania istniejącego aliasu (SQLSTATE 1062) -> 409
   - nieoczekiwany błąd połączenia/bazy PDO            -> 500 (szczegóły tylko w error_log)
7. Sukces: przekierowanie PRG (Location: admin.php?..., 303) + exit
```

---

## 4. Scenariusze testowe (weryfikacja poprawności)

### Próba 1: Dostęp do panelu
- **Kroki:** Wejdź na `admin/admin.php` bez logowania. Następnie wyślij bezpośrednie żądania `POST` (z poprawnym tokenem CSRF, ale bez aktywnej sesji administratora) z akcjami `dodaj`, `zapisz` oraz `usun`.
- **Wynik oczekiwany:** Bez logowania widoczny jest wyłącznie formularz logowania (brak listy podstron i formularzy edycji). Każde bezpośrednie żądanie `POST` zapisu/usunięcia zwraca kod HTTP `403`, a zawartość tabeli `page_list` w bazie danych pozostaje bez zmian.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — niezalogowany użytkownik widzi tylko formularz logowania, a próby wykonania `POST` dla `dodaj`, `zapisz` i `usun` zwróciły status `403 Forbidden` bez modyfikacji rekordów w bazie.

### Próba 2: Logowanie i sesja
- **Kroki:** Wybierz produkt w katalogu sklepu (zapis w sesji), a następnie w `admin/admin.php` wpisz błędne hasło. Po nieudanej próbie zaloguj się poprawnymi danymi, sprawdź identyfikator ciasteczka `PHPSESSID` w narzędziach deweloperskich, wyloguj się przyciskiem „Wyloguj”, spróbuj wysłać `POST` zapisu i wróć do katalogu sklepu.
- **Wynik oczekiwany:** Błędne hasło ponownie wyświetla formularz logowania z komunikatem błędu bez ustawiania flagi zalogowania. Poprawne logowanie zmienia identyfikator sesji i otwiera panel zarządzania. Po wylogowaniu próba zapisu jest odrzucana (`403`), natomiast wcześniejszy wybór produktu w katalogu sklepu pozostaje zachowany.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — błędne dane zwróciły formularz z komunikatem błędu, poprawne logowanie zregenerowało `PHPSESSID` i otworzyło panel, po wylogowaniu zapis został zablokowany (`403`), a produkt wybrany wcześniej w sklepie nadal był zapamiętany.

### Próba 3: Dodanie i publikacja
- **Kroki:** W panelu wybierz „Nowa podstrona”, utwórz stronę z odznaczonym polem „Publikuj” (szkic), sprawdź menu sklepu i bezpośredni adres `?idp=nowy-alias`. Następnie edytuj tę stronę, zaznacz „Publikuj” i zapisz. Na koniec spróbuj dodać kolejną podstronę z identycznym aliasem.
- **Wynik oczekiwany:** Szkic jest widoczny na liście w panelu, ale nie pojawia się w menu sklepu i nie jest dostępny publicznie. Po opublikowaniu strona pojawia się w nawigacji i otwiera się pod swoim adresem. Próba dodania duplikatu aliasu zwraca kod HTTP `409` bez utworzenia nowego rekordu.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — szkic był ukryty w sklepie, po zaznaczeniu publikacji od razu pojawił się w menu i pod swoim adresem, a ponowne użycie tego samego aliasu zwróciło status `409 Conflict` i komunikat błędu bez dodania duplikatu.

### Próba 4: Edycja i odświeżenie
- **Kroki:** Otwórz edycję istniejącej podstrony, zmień tytuł i treść, zapisz zmiany (obserwując zakładkę Sieć w narzędziach deweloperskich), a następnie naciśnij `F5` (odśwież stronę). Ponownie otwórz edycję i kliknij „Zapisz zmiany” bez modyfikowania żadnego pola.
- **Wynik oczekiwany:** `id` oraz `alias` strony pozostają niezmienione. W zakładce Sieć widać odpowiedź `POST 303`, a po niej `GET 200`; odświeżenie strony wykonuje wyłącznie `GET` i nie ponawia zapisu. Zapis bez zmiany wartości pól również kończy się przekierowaniem `303` i komunikatem powodzenia.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — `id` i `alias` nie uległy zmianie, zapis wykonał sekwencję `POST 303` -> `GET 200`, odświeżenie nie wysłało ponownie formularza, a zapis niezmienionych pól zakończył się sukcesem.

### Próba 5: Usuwanie i strona główna
- **Kroki:** Wywołaj żądanie `GET admin.php?akcja=usun&id=2`, a na ekranie potwierdzenia kliknij „Anuluj”. Następnie wejdź ponownie i kliknij „Potwierdź usunięcie”. Spróbuj również wywołać usunięcie (`GET` i `POST`) oraz wyłączenie publikacji (`POST` bez zaznaczonego checkboxa „Publikuj”) dla strony o aliasie `glowna`.
- **Wynik oczekiwany:** Żądanie `GET` ani kliknięcie „Anuluj” nie usuwa rekordu. Dopiero potwierdzony `POST` usuwa wyłącznie wskazany rekord. Próba usunięcia lub odpublikowania strony `glowna` zwraca kod HTTP `409` i nie zmienia jej stanu w bazie, podczas gdy inne strony działają normalnie.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — `GET` i anulowanie nie naruszyły danych, potwierdzony `POST` usunął tylko wybraną podstronę, a próby usunięcia lub wyłączenia strony `glowna` zostały zablokowane kodem `409 Conflict`.

### Próba 6: Walidacja i token CSRF
- **Kroki:** Wyślij żądania `POST` z pustym tytułem, z `id=0`, z tablicą `id[]=1` oraz z niepoprawnym aliasem (np. zawierającym wielkie litery lub znaki specjalne). Następnie wyślij żądanie dla nieistniejącego dodatniego `id` (np. `id=999999`), a na koniec żądanie z brakującym lub zmodyfikowanym polem `csrf_admin`.
- **Wynik oczekiwany:** Błędy formatu danych wejściowych zwracają kod HTTP `400`, nieistniejące dodatnie `id` zwraca `404`, a brak lub niezgodność tokenu CSRF zwraca `403`. W żadnym z przypadków dane w bazie nie ulegają zmianie.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — wszystkie nieprawidłowe wartości wejściowe zwróciły `400 Bad Request`, nieistniejące `id` zwróciło `404 Not Found`, błędny/brakujący token CSRF zwrócił `403 Forbidden`, a tabela `page_list` pozostała nienaruszona.

### Próba 7: Treść HTML i stare funkcje
- **Kroki:** W treści edytowanej podstrony wstaw kod `<script>alert(1)</script>`, atrybut `onclick="alert(1)"` oraz znacznik `</textarea><script>alert(1)</script>`, a także polskie znaki (`ąęćłńóśźż`) i osadzony film YouTube (`iframe`). Zapisz zmiany i sprawdź zarówno formularz edycji w panelu, jak i widok publiczny sklepu oraz działanie 3 filmów, AJAX-a i wyboru produktu w katalogu.
- **Wynik oczekiwany:** `HTMLPurifier` wycina niebezpieczne znaczniki i atrybuty zdarzeń, a escapowanie w formularzu zapobiega ucieczce z pola `textarea` — żaden skrypt nie wykonuje się ani w panelu, ani w sklepie. Polskie znaki, 3 filmy YouTube, obsługa AJAX oraz katalog z sesją działają poprawnie.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — kod JS oraz `onclick` zostały usunięte, `</textarea>` nie złamało struktury formularza, a polskie znaki, osadzone filmy YouTube, zapytania AJAX i sesja katalogu działały bez zakłóceń.

### Próba 8: Awaria połączenia panelu
- **Kroki:** W pliku `admin/cfg_admin.php` ustaw błędny numer portu bazy danych (np. `3307` zamiast `3306`), po czym otwórz `admin/admin.php` oraz publiczną stronę sklepu `index.php`. Po wykonaniu próby przywróć poprawny port `3306`.
- **Wynik oczekiwany:** Panel administratora zwraca kod HTTP `500` oraz ogólny komunikat błędu bez ujawniania hasła, nazwy użytkownika ani śladu stosu PDO. Publiczny odczyt sklepu korzystający z `cfg.php` nadal działa poprawnie.
- **Wynik rzeczywisty:** Zgodny z oczekiwanym — po zmianie portu `admin/admin.php` zwrócił status `500 Internal Server Error` z ogólnym komunikatem dla użytkownika (szczegóły trafiły wyłącznie do logu serwera), podczas gdy `index.php` ładował się normalnie; po teście przywrócono port `3306`.