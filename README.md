# Aktualności FEER w mailach Mautica 5 i 6

Plugin wstawia do maili najnowsze aktualności z feer.org.pl. Pobiera je raz na 30 minut, więc wysyłka do setek odbiorców daje jedno zapytanie do strony, a nie setki. Każdy token ma wersję HTML i wersję tekstową.

![Podgląd: {feer_news_featured} i {feer_news_latest} z aktualnościami z feer.org.pl](docs/podglad-maila.png)

## Tokeny

| Token | Co wstawia |
|---|---|
| `{feer_news_latest}` | 3 najnowsze aktualności jako listę: zdjęcie, data, kategoria, tytuł, zajawka, link (liczbę zmienisz parametrem `feer_news_default_limit`) |
| `{feer_news_latest:5}` | tyle najnowszych, ile podasz po dwukropku (1–20) |
| `{feer_news_featured}` | najnowszą aktualność w większym układzie: duże zdjęcie, tytuł, zajawka, przycisk |

Tokeny są widoczne w podpowiedziach edytora maili. Działają w treści HTML, w wersji tekstowej i w podglądzie maila w przeglądarce. W wersji tekstowej każda aktualność to tytuł, data, zajawka i adres. Gdy mail nie ma własnej wersji tekstowej, Mautic tworzy ją z HTML-a. Tokenów nie wstawiaj do tematu maila.

## Skąd bierze dane

Domyślnie z kanału RSS `https://feer.org.pl/aktualnosci/rss.xml` (tytuł, adres, data, kategoria, zdjęcie z `media:content`, zajawka z `content:encoded`). Endpoint `https://feer.org.pl/api/news` dziś nie istnieje (zwraca 404). Gdy powstanie, wystarczy zmienić `feer_news_endpoint`. Klient sam rozpozna JSON i RSS.

W JSON-ie przyjmuje listę albo obiekt z kluczem `data`, `news` lub `items`. Rozpoznaje typowe pola API Laravela:

| Dane | Pola |
|---|---|
| tytuł | `title`, `name` |
| adres | `url`, `link`, `permalink`, a bez nich `slug` → `/aktualnosci/<slug>` |
| zajawka | `excerpt`, `summary`, `lead`, `description`, `intro` (bez HTML, do 220 znaków) |
| data | `published_at`, `publishedAt`, `date`, `created_at` → `05.12.2026` |
| zdjęcie | `image_url`, `image`, `thumbnail`, `featured_image`, `cover` (tekst albo `{url}`) |
| kategoria | `category` (tekst albo `{name}`) |

Adresy względne (`/storage/…`) zamienia na pełne. Wpisy bez tytułu albo bez poprawnego adresu pomija.

## Gdy strona nie odpowiada

- Zapytanie ma limit 5 sekund, więc kolejka wysyłki nie stoi.
- Błąd HTTP, przekroczony czas albo pusta odpowiedź trafiają do logu Mautica. Wysyłka idzie dalej.
- Plugin bierze wtedy ostatnią udaną odpowiedź (trzymaną do 7 dni). Jeśli takiej nie ma, wstawia `feer_news_fallback_text` albo pusty ciąg.
- Po błędzie przez minutę nie ponawia zapytania, żeby nie dokładać obciążenia stronie.

## Wygląd i dostępność

Szablony Twig są w `Resources/views/Email/`: `news_list.html.twig` (lista), `news_featured.html.twig` (wyróżniona), `news_list.txt.twig` (tekst). Wygląd zmienisz w nich, bez ruszania PHP.

- Układ na tabelach ze stylami inline, bez flexboksa i grida, więc działa też w Outlooku.
- Tabele układu mają `role="presentation"`, więc czytnik ekranu nie czyta ich jako tabel z danymi.
- Każde zdjęcie ma `alt` z tytułem aktualności.
- Linki mają treść „Czytaj więcej: <tytuł>”, a nie „kliknij tutaj”.
- Kontrast: tekst #1D1D1A, daty #555555, linki #0F56D9 na białym, wszystko powyżej 4,5:1. Przycisk ma biały tekst na #0F56D9 (6,3:1).
- Daty są w znaczniku `<time datetime="…">`.

Zdjęcia z feer.org.pl są w formacie WebP. Gmail i Apple Mail je pokazują, ale Outlook na Windowsie nie. Tam czytelnik zobaczy tekst z `alt`. Jeśli to przeszkadza, ustaw `feer_news_show_images` na `false`.

## Parametry

W `config/local.php` Mautica:

```php
'feer_news_endpoint'      => 'https://feer.org.pl/aktualnosci/rss.xml',
'feer_news_api_key'       => '',              // gdy endpoint wymaga klucza
'feer_news_auth_header'   => 'Authorization', // wysyła „Bearer <klucz>”; inna nazwa, np. X-API-Key, wysyła sam klucz
'feer_news_cache_ttl'     => 1800,            // sekundy
'feer_news_timeout'       => 5,               // sekundy
'feer_news_default_limit' => 3,
'feer_news_show_images'   => true,
'feer_news_fallback_text' => '',
'feer_news_more_url'      => 'https://feer.org.pl/aktualnosci', // link „Wszystkie aktualności” pod listą (pusty = bez linku)
```

Po zmianie wyczyść cache Mautica.

## Odświeżenie przed ważną wysyłką

```bash
php bin/console mautic:feer:clear-cache
```

Komenda czyści bufor, od razu pobiera aktualności na nowo i pokazuje najnowszą. `--no-warm` tylko czyści.

## Instalacja

Mautic 5 albo 6, PHP 8.1 lub nowszy:

```bash
cd /ścieżka/do/mautica/plugins
git clone https://github.com/ziemowit-gil/mautic-feer-news.git MauticFeerNewsBundle
cd ..
php bin/console cache:clear
php bin/console mautic:plugins:reload
```

Na marketing.feer.org.pl (MyDevil s89) katalog `plugins` jest w `~/domains/marketing.feer.org.pl/public_html`, a konsola to `~/mautic/bin/console`. Plugin pojawi się w Ustawienia → Pluginy jako „Aktualności FEER w mailach”.

Instalacja na marketing.feer.org.pl (5.12.2026):

![Instalacja: git clone, cache:clear, mautic:plugins:reload, mautic:feer:clear-cache](docs/instalacja.png)

## Testy

```bash
cd Tests && composer install && vendor/bin/phpunit
```

Testy nie potrzebują Mautica ani dostępu do sieci. Sprawdzają odczyt JSON-a i RSS-u z feer.org.pl, bufor (jedno zapytanie na kilka wywołań), klucz API, limit czasu, błąd 500, przekroczony czas, pustą odpowiedź, powrót do ostatniej udanej odpowiedzi, HTML (alt, linki, brak flexa i grida), wersję tekstową, tekst zapasowy i tokeny z liczbą.

## Licencja

GPL-3.0-or-later. Autor: Ziemowit Gil <ziemowit.gil@gmail.com>.
