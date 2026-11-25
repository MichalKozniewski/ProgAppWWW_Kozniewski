-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 25, 2026 at 09:26 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `moja_strona`
--

-- --------------------------------------------------------

--
-- Table structure for table `page_list`
--

CREATE TABLE `page_list` (
  `id` int(10) UNSIGNED NOT NULL COMMENT 'trwały identyfikator rekordu',
  `alias` varchar(20) NOT NULL COMMENT 'identyfikator z adresu, np. glowna lub filmy.',
  `page_title` varchar(255) NOT NULL COMMENT 'tytuł strony i etykieta linku w menu.',
  `page_content` text NOT NULL COMMENT 'fragment HTML bez szablonu dokumentu.',
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 oznacza publikację, 0 szkic'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_polish_ci;

--
-- Dumping data for table `page_list`
--

INSERT INTO `page_list` (`id`, `alias`, `page_title`, `page_content`, `status`) VALUES
(1, 'glowna', 'TechPunkt – Strona główna', '<section id=\"demo-animacje\">\r\n                <h2>\r\n                    Przyciski\r\n                </h2> \r\n                <div class=\"buttons_coll\">\r\n                    <button type=\"button\" class=\"buttony\" id=\"buttonA\" aria-pressed=\"false\">A: kliknij</button>\r\n                    <button type=\"button\" class=\"buttony\" id=\"buttonB\">B: najedź lub fokus</button>\r\n                    <button type=\"button\" class=\"buttony\" id=\"buttonC\">C: kliknij, aby rosnąć</button>\r\n                    <button type=\"button\" id=\"reset\">Resetuj A i C</button>\r\n                </div>\r\n                    <div role=\"status\" id=\"status-C\">Kroki: 0 z 5</div>\r\n            </section>\r\n            <section class=\"ajax\" id=\"ajax\">\r\n                <button type=\"button\" id=\"sprawdz-serwer\">Sprawdź serwer</button>\r\n                <div role=\"status\" id=\"wynik-serwer\"></div>\r\n            </section>\r\n            <div  class=\"katalog\">\r\n            <article class=\"karta\">\r\n                <h2>HyperX Alloy Origins 2 65</h2>\r\n                <img src=\"img/Klawiatura-HYPERX-Alloy-Origins-2-65-RGB-1.png\" alt=\"Klawiatura HYPERX Alloy Origins\" width=\"941\" height=\"500\">\r\n                <p>Kompaktowa klawiatura mechaniczna 65% z podświetleniem RGB, stworzona dla graczy.</p>\r\n                <p class=\"cena\">339,00 zł</p>\r\n                <a href=\"index.php?idp=produkt\">Dowiedz się więcej</a>\r\n            </article>\r\n            <article class=\"karta\">\r\n                <h2>Razer DeathAdder Essential</h2>\r\n                <img src=\"img/Mysz-RAZER-DeathAdder-Essential-Czarny-2.png\" alt=\"Mysz-RAZER-DeathAdder-Essential-Czarny-2\" width=\"3565\" height=\"1568\">\r\n                <p>Ergonomiczna mysz gamingowa z optycznym sensorem 6400 DPI i pięcioma programowalnymi przyciskami.</p>\r\n                <p class=\"cena\">99,00 zł</p>\r\n            </article>\r\n            <article class=\"karta\">\r\n                <h2>Mad Dog GH800</h2>\r\n                <img src=\"img/Sluchawki-MAD-DOG-GH800-7.1-GH800-skos-dol-tecza.png\" alt=\"Sluchawki-MAD-DOG-GH800-7\" width=\"1861\" height=\"1956\">\r\n                <p>Przewodowe słuchawki gamingowe z dźwiękiem przestrzennym 7.1, podświetleniem RGB i odpinanym mikrofonem.</p>\r\n                <p class=\"cena\">249,00 zł</p>\r\n            </article>\r\n            </div>', 1),
(2, 'szkic', 'TechPunkt – Szkic', '<p>Treść w przygotowaniu.</p>', 0),
(3, 'kontakt', 'TechPunkt – Kontakt', '\r\n            <p class=\"info-komunikat\">\r\n                Podgląd lokalny. Formularz nie wysyła wiadomości.\r\n            </p>\r\n            <form action=\"index.php?idp=kontakt\" method=\"get\" id=\"formularz-kontakt\">\r\n                \r\n                <div class=\"pole\">\r\n                    <label for=\"email\">Adres email</label>\r\n                    <input type=\"email\" name=\"email\" required id=\"email\" placeholder=\"np. nazwa@cos.com\">\r\n                </div>\r\n                \r\n                <div class=\"pole\">\r\n                <label for=\"produkt\">Wybierz produkt *</label>\r\n                    <select name=\"produkt\" required id=\"produkt\">\r\n                        <option value=\"\">Wybierz produkt</option>\r\n                        <option value=\"klawiatura\">HyperX Alloy Origins 2 65</option>\r\n                        <option value=\"sluchawki\">Mad Dog GH800</option>\r\n                        <option value=\"mysz\">Razer DeathAdder Essential</option>\r\n                    </select>\r\n                </div>\r\n                \r\n                <div class=\"pole\">\r\n                    <label for=\"ilosc\">Podaj ilość 1-5</label>\r\n                    <input type=\"number\" name=\"ilosc\" required min=\"1\" max=\"5\" step=\"1\" id=\"ilosc\">\r\n                </div>\r\n                \r\n                <div id=\"wycena\" aria-live=\"polite\"></div> \r\n\r\n                <div class=\"pole\">\r\n                    <label for=\"wiadomosc\">Wyślij wiadomosc 10-500</label>\r\n                    <textarea name=\"wiadomosc\" required minlength=\"10\" maxlength=\"500\" id=\"wiadomosc\" aria-describedby=\"error\"></textarea>\r\n                </div>\r\n                \r\n                <div id=\"error\" hidden role=\"alert\"></div>\r\n                \r\n                <div class=\"pole\">\r\n                    <button type=\"submit\">Sprawdź zapytanie</button>\r\n                </div>\r\n            </form> \r\n            <div id=\"podsumowanie\" hidden></div>\r\n', 1),
(4, 'produkt', 'TechPunkt – Produkt', '\r\n            <h2>HyperX Alloy Origins 2 65</h2>\r\n            <img src=\"img/Klawiatura-HYPERX-Alloy-Origins-2-65-RGB-1.png\" alt=\"Klawiatura-HYPERX-Alloy-Origins-2-65-RGB-1\" width=\"941\" height=\"500\">\r\n            <p>Kompaktowa klawiatura <strong>mechaniczna w formacie 65%</strong>, przeznaczona dla graczy. Zajmuje mało miejsca na biurku, a mimo to zachowuje klawisze strzałek. Podświetlenie <em>RGB</em> pozwala dopasować wygląd do własnego stanowiska, a przewodowe połączenie zapewnia stabilne działanie.</p>\r\n            <p class=\"cena\">339,00 zł</p>\r\n\r\n            <h3>Cechy produktu</h3>\r\n            <ul>\r\n                <li>Przełączniki mechaniczne</li>\r\n                <li>Podświetlenie RGB</li>\r\n                <li>Kompaktowy format 65%</li>\r\n                <li>Połączenie przewodowe</li>\r\n            </ul>\r\n\r\n            <h3>Parametry techniczne</h3>\r\n            <div class=\"tabela-wrap\">\r\n            <table>\r\n                <caption>Specyfikacja techniczna klawiatury</caption>\r\n                <thead>\r\n                    <tr>\r\n                        <th scope=\"col\">Parametr</th>\r\n                        <th scope=\"col\">Wartość</th>\r\n                    </tr>\r\n                </thead>\r\n                <tbody>\r\n                    <tr>\r\n                        <td>Przeznaczenie</td>\r\n                        <td>Gaming</td>\r\n                    </tr>\r\n                    <tr>\r\n                        <td>Przełączniki</td>\r\n                        <td>Mechaniczne</td>\r\n                    </tr>\r\n                    <tr>\r\n                        <td>Łączność</td>\r\n                        <td>Przewodowa</td>\r\n                    </tr>\r\n                    <tr>\r\n                        <td>Podświetlenie</td>\r\n                        <td>RGB</td>\r\n                    </tr>\r\n                </tbody>\r\n            </table>\r\n            </div>\r\n            <a href=\"index.php?idp=kontakt\">Zapytaj o produkt</a>', 1),
(5, 'filmy', 'TechPunkt – Filmy', '<section class=\"filmy-sekcja\">\r\n    <h2>Wideorecenzje i testy sprzętu</h2>\r\n\r\n    <article class=\"film-karta\">\r\n        <h3>Najlepsze klawiatury mechaniczne do 250 zł – Komputronik Gaming</h3>\r\n        <iframe\r\n            class=\"film-ramka\"\r\n            src=\"https://www.youtube.com/embed/5P4zPoA80UA\"\r\n            title=\"Najlepsze klawiatury mechaniczne do 250 zł w 2025 roku – test i porównanie\"\r\n            allow=\"accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\"\r\n            referrerpolicy=\"strict-origin-when-cross-origin\"\r\n            allowfullscreen>\r\n        </iframe>\r\n        <p class=\"film-link\">\r\n            <a href=\"https://www.youtube.com/watch?v=5P4zPoA80UA\" target=\"_blank\" rel=\"noopener noreferrer\">\r\n                Obejrzyj materiał bezpośrednio w serwisie YouTube\r\n            </a>\r\n        </p>\r\n    </article>\r\n\r\n    <article class=\"film-karta\">\r\n        <h3>Najlepsze myszki gamingowe do 400 zł – Komputronik Gaming</h3>\r\n        <iframe\r\n            class=\"film-ramka\"\r\n            src=\"https://www.youtube.com/embed/HXdU_fcZRpA\"\r\n            title=\"To jest najlepsza myszka do 400 zł – zestawienie i porównanie modeli\"\r\n            allow=\"accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\"\r\n            referrerpolicy=\"strict-origin-when-cross-origin\"\r\n            allowfullscreen>\r\n        </iframe>\r\n        <p class=\"film-link\">\r\n            <a href=\"https://www.youtube.com/watch?v=HXdU_fcZRpA\" target=\"_blank\" rel=\"noopener noreferrer\">\r\n                Obejrzyj materiał bezpośrednio w serwisie YouTube\r\n            </a>\r\n        </p>\r\n    </article>\r\n\r\n    <article class=\"film-karta\">\r\n        <h3>Recenzja myszki Razer DeathAdder Essential – Radojones</h3>\r\n        <iframe\r\n            class=\"film-ramka\"\r\n            src=\"https://www.youtube.com/embed/6ocS3DZloFw\"\r\n            title=\"Czy warto kupić najtańszą myszkę od Razer? – recenzja Razer DeathAdder Essential\"\r\n            allow=\"accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share\"\r\n            referrerpolicy=\"strict-origin-when-cross-origin\"\r\n            allowfullscreen>\r\n        </iframe>\r\n        <p class=\"film-link\">\r\n            <a href=\"https://www.youtube.com/watch?v=6ocS3DZloFw\" target=\"_blank\" rel=\"noopener noreferrer\">\r\n                Obejrzyj materiał bezpośrednio w serwisie YouTube\r\n            </a>\r\n        </p>\r\n    </article>  \r\n</section>', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `page_list`
--
ALTER TABLE `page_list`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `alias` (`alias`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `page_list`
--
ALTER TABLE `page_list`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'trwały identyfikator rekordu', AUTO_INCREMENT=6;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
