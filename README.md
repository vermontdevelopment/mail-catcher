# vermontdevelopment/mail-catcher

Vlastný mail transport `catcher` pre Laravel (9–13, PHP 8.1+). Odchádzajúce maily **nedoručuje**, ale ukladá ich do DB tabuľky
`caught_mails` a surový `.eml` + prílohy na disk. Zobrazuje ich v UI aplikácie na `/mail-catcher` (Blade, polling).

**Produkcia:** balík je predvolene vypnutý. Routy, plánovač a transport sa zaregistrujú len keď je `MAIL_CATCHER_ENABLED=true`
**a zároveň** `APP_ENV` je v allowliste `local`, `localhost`, `staging`, `stage`. Inak `MAIL_MAILER=catcher` zlyhá chybou
(`Unsupported mail transport [catcher]`), mail sa nikdy ticho nestratí. Migrácia beží všade, na produkcii tabuľka zostane prázdna.

## Nasadenie

### 1. Pridanie do projektu (lokálne, raz)

1. Do `composer.json` projektu pridaj repozitár:
   ```json
   "repositories": [
       {"type": "vcs", "url": "https://github.com/vermontdevelopment/mail-catcher.git"}
   ]
   ```
2. `composer require vermontdevelopment/mail-catcher`
   Vyžaduje PHP rozšírenie `ext-zip`.
3. Urči, kto má prístup k UI: definuj gate `viewMailCatcher` v `AuthServiceProvider` projektu:
   ```php
   // Only super admins can open the mail catcher
   Gate::define('viewMailCatcher', fn ($user) => $user->hasRole('super-admin'));
   ```
   Bez tohto kroku dostane na stage každý 403 (podrobnosti v časti [Prístup](#prístup-gate-viewmailcatcher)).
4. Lokálne vyskúšaj: `php artisan migrate`, do `.env` `MAIL_MAILER=catcher` a `MAIL_CATCHER_ENABLED=true`, pošli mail
   a otvor `/mail-catcher`.
5. Commitni `composer.json`, `composer.lock` a `AuthServiceProvider` a nasaď ako bežnú zmenu.

### 2. Stage (server)

1. Bežný deploy: `composer install` a `php artisan migrate` (ak ich deploy nespúšťa sám).
   Server musí mať prístup k privátnemu GitHub repozitáru balíka (SSH kľúč alebo token pre Composer) a PHP `ext-zip`.
2. Do `.env` na serveri:
   ```dotenv
   MAIL_MAILER=catcher
   MAIL_CATCHER_ENABLED=true
   ```
   `APP_ENV` musí byť v allowliste (`staging` alebo `stage`), inak sa balík neaktivuje. Ostatné premenné sú voliteľné
   (pozri [Možnosti](#možnosti)).
3. `php artisan config:cache` a `php artisan horizon:terminate` (alebo `queue:restart`). Workery držia starý config.
4. Cron `* * * * * php artisan schedule:run` musí bežať (denné mazanie starých mailov). Väčšinou už beží.
5. Overenie:
   ```bash
   php artisan tinker --execute="Mail::raw('Test', fn (\$message) => \$message->to('test@example.com')->subject('Mail catcher test'));"
   ```
   potom otvor `https://<app>/mail-catcher`.

### 3. Produkcia

V `.env` sa nenastavuje nič, `MAIL_MAILER` zostáva `smtp`. `composer install` balík nainštaluje (je v `require`), ale je neaktívny:
žiadne routy, plánovač ani transport. Migrácia len vytvorí prázdnu tabuľku. Server potrebuje rovnako prístup k repozitáru a `ext-zip`.

### Vypnutie / návrat na SMTP

`MAIL_MAILER=smtp`, `MAIL_CATCHER_ENABLED=false`, potom `php artisan config:cache` a `php artisan horizon:terminate`.
Dáta zostanú, kým tabuľku `caught_mails` a adresár na disku nezmažeš ručne.

### Vývoj balíka v projekte (path repository, voliteľné)

Len keď upravuješ samotný balík a chceš zmeny hneď vidieť v projekte:

1. Do `composer.json` projektu dočasne:
   ```json
   "repositories": [
       {"type": "path", "url": "../packages/mail-catcher", "options": {"symlink": true}}
   ]
   ```
2. `composer require vermontdevelopment/mail-catcher:@dev`
3. Pri Dockeri musí byť adresár `packages` v kontajneri, napr. v `docker-compose.override.yml`:
   ```yaml
   services:
       laravel.test:
           volumes:
               - '../packages:/var/www/packages'
   ```
4. Tieto zmeny `composer.json`/`composer.lock` necommituj, pred commitom vráť `vcs` repozitár.

## Možnosti

Všetko sa nastavuje cez `.env`:

| Premenná | Predvolene | Popis |
|---|---|---|
| `MAIL_CATCHER_ENABLED` | `false` | Hlavný vypínač |
| `MAIL_CATCHER_ROUTE_PREFIX` | `mail-catcher` | URL prefix UI; prázdna hodnota = predvolený |
| `MAIL_CATCHER_MIDDLEWARE` | `auth` | Middleware trás okrem `web` a `can:viewMailCatcher` (zoznam oddelený čiarkou) |
| `MAIL_CATCHER_DISK` | `local` | Disk pre `.eml` a prílohy |
| `MAIL_CATCHER_DIRECTORY` | `mail-catcher` | Adresár na disku; nesmie byť prázdny ani obsahovať `..` |
| `MAIL_CATCHER_RETENTION_DAYS` | `14` | Po koľkých dňoch sa maily mažú (minimum 1) |
| `MAIL_CATCHER_POLLING_INTERVAL` | `5` | Interval pollingu v UI v sekundách (minimum 1) |
| `MAIL_CATCHER_PER_PAGE` | `50` | Počet mailov na stránku (1 až 500) |

- `environments` (allowlist prostredí) zámerne **nie je** v env, kvôli bezpečnosti produkcie. Zmení sa len publikovaním configu.
- Middleware `web` balík pridáva vždy sám. Parametre s čiarkou (napr. `throttle:60,1`) sa cez env zadať nedajú, publikuj config.

### Prístup (gate `viewMailCatcher`)

Každá route balíka prechádza dvoma kontrolami, každá rieši niečo iné:

| Kontrola | Rieši | Nastavuje sa |
|---|---|---|
| `MAIL_CATCHER_MIDDLEWARE` (predvolene `auth`) | či je používateľ **prihlásený** (prípadne iný guard, napr. `auth:admin`) | `.env` |
| gate `viewMailCatcher` | **ktorí** prihlásení majú prístup | kód projektu (`AuthServiceProvider`) |

Predvolený gate balíka pustí prihlásených len v prostredí `local`. Na stage je zatvorený, kým ho projekt nedefinuje.
Je to zámer: zachytené maily obsahujú aj citlivé údaje (napr. heslá v uvítacích mailoch) a nesmú byť omylom
dostupné všetkým prihláseným (napr. externým partnerom). Rovnako to robí Laravel Horizon (`viewHorizon`).

Balík nepočíta so Spatie ani inou knižnicou práv, gate je štandardný Laravel mechanizmus a funguje v každom projekte.
Prístup sa dá určiť dvoma spôsobmi, stačí jeden:

1. **Gate v kóde** (napr. podľa roly), pozri krok 3 nasadenia.
2. **Spatie permission bez kódu.** Ak projekt používa `spatie/laravel-permission` so zapnutým
   `register_permission_check_method` (predvolene áno), stačí vytvoriť permission s názvom `viewMailCatcher` a priradiť ju
   roli alebo používateľom. Spatie ju cez gate overí sám a prístup sa dá meniť v administrácii bez deployu.
   Permission však treba dostať do DB na každom prostredí (migrácia, seeder alebo ručne).

`MAIL_CATCHER_MIDDLEWARE` na práva nepoužívaj, ponechaj `auth`.

### Funkcie UI

- **Stav prečítané/neprečítané** zdieľaný pre všetkých (stĺpec `read_at`). Otvorenie detailu označí mail ako prečítaný,
  počet neprečítaných je v hornej lište.
- **Hromadné akcie** nad vybranými mailmi: prečítané / neprečítané, zmazať, stiahnuť `.eml` ako ZIP. Mazanie zmaže aj súbory na disku.
- **„Všetky“ akcie rešpektujú všetky aktívne filtre** (hľadanie, len neprečítané, hľadanie v obsahu). Pri aktívnom filtri sa menia
  na „Označiť nájdené ako prečítané“ a „Zmazať nájdené“ (potvrdenie ukazuje aktuálny počet nájdených).
  Zmazať všetko nikdy nezasiahne maily zachytené počas mazania.
- **Filtre zoznamu** (v query stringu): `?search=` v predmete a adresách (odosielateľ, príjemcovia, cc, bcc) bez ohľadu na veľkosť písmen,
  `?unread=1` len neprečítané, `?body=1` hľadá aj v HTML a textovom obsahu mailu. Pri hľadaní sa zoznam aj stránkovanie automaticky obnovujú.
- **Kontext zoznamu sa zachová.** Odkaz „Späť na zoznam“ a presmerovanie po „Označiť ako neprečítané“ / „Zmazať“ v detaile
  vrátia na rovnakú stranu s rovnakými filtrami.
- **Detail**: predchádzajúci/nasledujúci mail („Novší“ / „Starší“) v rámci aktívnych filtrov, označiť ako neprečítané, stiahnuť `.eml`,
  zmazať (s potvrdením). Raw správa sa načíta až po otvorení záložky.
- **Náhľad HTML** sa dá prepnúť na šírku „Celá šírka“, „600 px“ alebo „Mobil 375 px“ (voľba sa pamätá v prehliadači).
- **Prílohy**: okrem stiahnutia ide PDF a obrázky (PNG, JPEG, GIF, WebP) otvoriť priamo v prehliadači cez „Otvoriť“. Iné typy (napr. HTML, SVG)
  sa z bezpečnostných dôvodov len sťahujú.
- **Záložka Text** je sivá, keď mail nemá textovú časť (iba HTML). Je to vlastnosť mailu, nie chyba catchera.
- Celý riadok zoznamu je klikateľný, výber sa pri automatickom obnovení zachová.

ZIP sa skladá do dočasného súboru na disku a po odoslaní sa zmaže.

### Mazanie starých mailov

`php artisan mail-catcher:prune` zmaže riadky aj adresáre starších ako `retentionDays`. Zmaže aj osirelé adresáre
(bez riadku v DB), ktorých všetky súbory sú staršie ako retencia. Plánuje sa denne, preto musí bežať `schedule:run`.

### Publikovanie

```bash
php artisan vendor:publish --tag=mail-catcher-config
php artisan vendor:publish --tag=mail-catcher-views
php artisan vendor:publish --tag=mail-catcher-lang
php artisan vendor:publish --tag=mail-catcher-migrations
```

### Testy

```bash
./test-all.sh
```

Potrebuje len Docker, PHP ani Composer na hoste netreba. Testy bežia na Laravel 9 (PHP 8.1) a Laravel 13 (PHP 8.5)
v jednorazových kontajneroch z `docker/test.Dockerfile`. Obrazy `mail-catcher-test:8.1` a `mail-catcher-test:8.5` sa vytvoria
pri prvom spustení (pár minút), ďalšie behy trvajú okolo 30 s. Stiahnuté balíky sa ukladajú do `~/.cache/mail-catcher-composer`.

L9 krok používa `--no-security-blocking`: Composer 2.9+ inak skryje všetky verzie Laravel 9–11 so security advisory.
Týka sa to len testovacieho `vendor/`. Oba kroky zdieľajú `vendor/` balíka a každý si ho preinštaluje.
