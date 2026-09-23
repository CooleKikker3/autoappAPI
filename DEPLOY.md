# De API live zetten op een eigen VPS

Dit is een stappenplan om de UpManagerAPI op een lege VPS te zetten, ingericht zodat er
later meer projecten naast kunnen draaien. Alles hieronder voer je zelf uit: de regels met
`$` draai je op je eigen computer, de rest op de VPS.

## Wat we gaan bouwen

Eén VPS met nginx ervoor. Nginx kijkt naar de domeinnaam in het verzoek en stuurt het door
naar het juiste project. Elk project krijgt:

* een eigen (sub)domein, bijvoorbeeld `autoapp.coenvink.com`
* een eigen map onder `/var/www/`
* een eigen PHP-FPM-pool, zodat een project dat vastloopt de rest niet meesleept
* een eigen certificaat van Let's Encrypt

Een tweede project toevoegen is straks stap 0, 5, 6, 7, 8 en 9 nog een keer. De rest doe
je maar één keer.

### Over gebruikers en rechten

Je kunt op deze VPS geen extra Linux-gebruikers aanmaken, dus je werkt als root en de
bestanden zijn van root. Dat werkt prima, maar het heeft twee gevolgen die je moet weten.

**Projecten zijn niet van elkaar afgeschermd.** Komen er straks meer projecten bij, dan
draaien die allemaal als `www-data` en kunnen ze in principe bij elkaars bestanden. Zet er
dus alleen dingen op die je zelf schrijft of vertrouwt, en deel geen wachtwoorden tussen
projecten die je gescheiden wilt houden.

**Je draait PHP nooit als root.** De webserver en PHP draaien als `www-data` — die gebruiker
bestaat al op elk systeem, die hoef je niet aan te maken. De code zelf is van root en
alleen-lezen voor `www-data`; alleen `storage/`, `bootstrap/cache/` en `database/` mag
`www-data` beschrijven. Dat is zelfs een tikje veiliger dan een eigen gebruiker per project,
want de applicatie kan zo haar eigen code niet overschrijven.

Daar hoort één vuistregel bij, en die is belangrijk:

> Draai `php artisan` altijd met `sudo -u www-data`, met als enige uitzondering
> `key:generate` uit stap 6 — die schrijft in `.env`, en dat bestand is van root.

Doe je dat niet, dan maakt root logbestanden en SQLite-hulpbestanden aan waar `www-data`
daarna niet meer in kan schrijven, en krijg je een half uur later een foutmelding waarvan de
oorzaak niet meer te zien is. Is `sudo` niet geïnstalleerd, gebruik dan
`runuser -u www-data -- php artisan ...` — dat zit altijd op het systeem.

### Waarom geen Docker?

Dat kan ook, maar het kost een extra laag om te begrijpen en te onderhouden. Voor een paar
PHP-projecten op één machine is nginx met PHP-FPM eenvoudiger en beter gedocumenteerd.
Draai je later iets dat een heel andere runtime nodig heeft, dan kun je dat ene project
alsnog in Docker zetten en nginx ernaartoe laten verwijzen.

### Over het certificaat

Je vroeg naar een SSH-certificaat, maar wat je bedoelt is een SSL/TLS-certificaat — dat is
wat `https://` mogelijk maakt. Certbot regelt dat inderdaad, gratis, van Let's Encrypt, en
vernieuwt het daarna vanzelf. SSH is iets anders: dat is de beveiligde verbinding waarmee
jij op de server inlogt, en die gebruikt sleutels in plaats van certificaten. Die kant is al
geregeld; hieronder gaat het alleen nog over het certificaat voor de website.

## Aannames

* De VPS draait **Ubuntu LTS** (24.04 of nieuwer). Op Debian werkt alles hetzelfde, op een
  enkele pakketnaam na.
* Je logt in als **root** en blijft dat doen.
* Je hebt een **domeinnaam** of kunt er een regelen. Zonder domeinnaam geen HTTPS van
  Let's Encrypt.
* Je kunt al met een **SSH-sleutel** als root inloggen; die heeft je VPS-aanbieder klaargezet.

Het domein `autoapp.coenvink.com` en het IP-adres `217.154.118.71` staan overal al ingevuld.
Zet je later een tweede project op deze VPS, dan is alleen de domeinnaam anders.

---

## Stap 0 — DNS instellen — klaar

Deze stap is al gedaan. Bij `coenvink.com` staan twee records voor `autoapp`:

| Type | Naam      | Waarde                 |
| ---- | --------- | ---------------------- |
| A    | `autoapp` | `217.154.118.71`       |
| AAAA | `autoapp` | `2a02:2479:13:7700::1` |

Controleren kan altijd met:

```
$ nslookup autoapp.coenvink.com
```

**Let op dat AAAA-record.** Let's Encrypt probeert bij de controle eerst IPv6 en valt daarna
niet terug op IPv4. Wijst dat adres naar deze VPS, dan moet nginx daar straks ook echt
antwoorden — vandaar de regels `listen [::]:80` en `listen [::]:443` in stap 8. Blijft
Certbot in stap 9 klagen dat hij de server niet kan bereiken terwijl IPv4 gewoon werkt, dan
is het bijna altijd dit. Haal het AAAA-record dan tijdelijk weg, vraag het certificaat aan,
en zet het terug zodra IPv6 op de server werkt.

---

## Stap 1 — Inloggen en de server bijwerken

```
$ ssh root@217.154.118.71
```

Werk alles bij en stel de tijdzone in. De API rekent met `Europe/Amsterdam`, dus dat scheelt
verwarring bij het lezen van logbestanden:

```
apt update && apt upgrade -y
timedatectl set-timezone Europe/Amsterdam
hostnamectl set-hostname vps
```

## Stap 2 — Firewall en automatisch bijwerken

```
apt install -y ufw fail2ban unattended-upgrades
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw enable
ufw status
```

Alleen poort 22 (SSH), 80 (HTTP) en 443 (HTTPS) staan nu open. `fail2ban` blokkeert adressen
die blijven proberen in te loggen, `unattended-upgrades` installeert beveiligingsupdates
vanzelf.

In veel handleidingen staat hier `ufw allow 'Nginx Full'` in plaats van die twee
poortnummers. Dat profiel komt mee met het nginx-pakket, en dat installeer je pas in stap 3 —
dus dan krijg je `ERROR: Could not find a profile matching 'Nginx Full'`. Met de poortnummers
maakt de volgorde niet uit, en het resultaat is precies hetzelfde.

```
dpkg-reconfigure --priority=low unattended-upgrades
```

## Stap 3 — Nginx, PHP en Composer installeren

```
apt install -y nginx git unzip sqlite3 sudo
apt install -y php-fpm php-cli php-mbstring php-xml php-curl php-sqlite3 php-zip php-bcmath php-intl
php -v
```

De API vraagt **PHP 8.3 of hoger**. Ubuntu levert hier **8.5**, dus dat zit goed en je hoeft
geen aparte bron toe te voegen. Hieronder staat overal `8.5` in de paden; controleer met
`php -v` of dat bij jou ook zo is.

Heeft een volgend project ooit een andere PHP-versie nodig, dan is de PPA van Ondřej je
uitweg. Je kunt daarmee meerdere versies naast elkaar draaien en per project kiezen welke de
pool gebruikt:

```
add-apt-repository ppa:ondrej/php
apt update
apt install -y php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl php8.3-sqlite3 php8.3-zip php8.3-bcmath php8.3-intl
```

Composer erbij:

```
cd /tmp
curl -sS https://getcomposer.org/installer -o composer-setup.php
php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f /tmp/composer-setup.php
composer -V
```

Zegt de installatie "successfully installed to: /tmp/composer", dan zijn die twee vlaggen niet
meegegaan. Verplaats hem dan alsnog, anders is `composer` alleen in `/tmp` te vinden:

```
mv /tmp/composer /usr/local/bin/composer
chmod +x /usr/local/bin/composer
```

Composer waarschuwt straks dat je hem als root draait. Dat is hier onvermijdelijk; zet deze
regel onderaan `/root/.bashrc` om die waarschuwing te laten rusten:

```
export COMPOSER_ALLOW_SUPERUSER=1
```

## Stap 4 — Nginx klaarmaken voor meerdere projecten

Standaard antwoordt nginx op álles met de standaardpagina, ook als iemand het kale IP-adres
intikt. Zet die uit en laat onbekende domeinnamen zwijgend afketsen:

```
rm /etc/nginx/sites-enabled/default
nano /etc/nginx/sites-available/000-default
```

```nginx
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;
    return 444;
}
```

```
ln -s /etc/nginx/sites-available/000-default /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
```

Elk project krijgt hierna zijn eigen bestand in `sites-available`, met zijn eigen
`server_name`. Nginx kiest op domeinnaam; alles wat niet klopt komt bij die 444 terecht.

## Stap 5 — De code op de server krijgen

Het project staat nu nog niet in Git. Dat is wel de prettigste manier om te deployen, want
dan is bijwerken straks één `git pull`. Maak op je eigen computer een repository:

```
$ cd C:\Users\pctco\Desktop\Projecten\UpManagerAPI
$ git init
$ git add .
$ git commit -m "Eerste versie"
```

Controleer voor de zekerheid dat `.env` en `vendor/` er niet in zitten — die staan al in
`.gitignore`, en dat hoort ook zo: de `.env` van de server maak je straks apart aan.

```
$ git status --ignored --short | Select-String "^!! \.env"
```

Maak daarna een repository aan op GitHub en push. Deze staat op
`CooleKikker3/autoappAPI`:

```
$ git remote add origin https://github.com/CooleKikker3/autoappAPI
$ git branch -M main
$ git push -u origin main
```

Die `git branch -M main` is geen formaliteit: `git init` maakt standaard een branch die
`master` heet, en het deploy-script in stap 14 haalt `origin main` op. Zonder die hernoeming
staat je code straks op een branch waar de server niet naar kijkt.

### Klonen op de server

De repository is openbaar, en dat maakt dit zo kort als het maar kan — geen sleutels, geen
tokens, niets om in te stellen:

```
git clone https://github.com/CooleKikker3/autoappAPI /var/www/upmanager-api
```

Elke update is daarna gewoon `git pull`, zonder dat de server ergens om vraagt. Voor een
volgend project is dit precies dezelfde regel met een andere URL en een andere map.

De afweging die daarbij hoort: er staan geen wachtwoorden in de repository — `.env` en de
database blijven buiten de commit — maar de opzet van je API is wel voor iedereen te lezen.
Wie een `user_token` wil raden weet zo dat het er vijf tekens zijn. De rem daarop is de
limiet van vijf pogingen per minuut, niet de onbekendheid van de code, dus dit is een
verdedigbare keuze. Alleen: zet er nooit een sleutel, wachtwoord of `.env` in.

### Als je hem later toch privé wilt

Dan moet er een of andere sleutel op de server staan. Een deploy key is daarvoor de nette
vorm: die hoort bij één repository en kan alleen lezen.

```
ssh-keygen -t ed25519 -N "" -C "upmanager-api" -f /root/.ssh/id_upmanager
cat /root/.ssh/id_upmanager.pub
```

Plak die publieke sleutel op GitHub onder *Settings → Deploy keys → Add deploy key*, zonder
schrijfrechten. Vertel SSH daarna welke sleutel bij welke repository hoort:

```
nano /root/.ssh/config
```

```
Host github-upmanager
    HostName github.com
    User git
    IdentityFile /root/.ssh/id_upmanager
    IdentitiesOnly yes
```

```
chmod 600 /root/.ssh/config
```

Daarna zet je de remote om naar de aangepaste hostnaam `github-upmanager` in plaats van
`github.com`:

```
cd /var/www/upmanager-api
git remote set-url origin git@github-upmanager:CooleKikker3/autoappAPI.git
git pull
```

Voor een volgend privéproject herhaal je dit met een nieuwe sleutel en een nieuw `Host`-blok.

**Liever geen GitHub?** Dan kun je de bestanden ook gewoon overzetten vanaf je eigen
computer, maar je bent daarna elke update handmatig aan het kopiëren:

```
$ scp -r . root@217.154.118.71:/var/www/upmanager-api
```

## Stap 6 — Laravel klaarzetten

```
cd /var/www/upmanager-api
composer install --no-dev --optimize-autoloader
cp .env.example .env
nano .env
```

Zet in `.env` in elk geval dit:

```
APP_NAME="Auto Reserveerapp"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://autoapp.coenvink.com

LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=/var/www/upmanager-api/database/database.sqlite
```

`APP_DEBUG=false` is belangrijk: anders stuurt Laravel bij een fout de complete stacktrace
naar de telefoon, inclusief stukken van je configuratie.

Genereer de sleutel. Dit is het ene artisan-commando dat je **als root** draait, want het
schrijft in `.env`:

```
php artisan key:generate
```

Zet dan de rechten goed. De code is van root en alleen-lezen voor de webserver; alleen de
drie mappen waar Laravel echt in schrijft gaan over naar `www-data`:

```
chmod 755 /var/www/upmanager-api
chown root:www-data /var/www/upmanager-api/.env
chmod 640 /var/www/upmanager-api/.env
chown -R www-data:www-data /var/www/upmanager-api/storage
chown -R www-data:www-data /var/www/upmanager-api/bootstrap/cache
chown -R www-data:www-data /var/www/upmanager-api/database
```

Die laatste regel is geen slordigheid: SQLite schrijft tijdelijke bestanden náást de
database, dus de hele map moet schrijfbaar zijn, niet alleen het `.sqlite`-bestand.

Vanaf hier geldt de vuistregel — artisan draait als `www-data`:

```
sudo -u www-data touch database/database.sqlite
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
```

`optimize` zet de configuratie en de routes in cache. Dat scheelt merkbaar in snelheid, maar
betekent ook dat je na élke wijziging aan `.env` of aan de routes opnieuw `php artisan
optimize` moet draaien. Dat zit straks in het deploy-script.

Optioneel maar aan te raden bij SQLite: zet de database in WAL-modus, dan kan er gelezen
worden terwijl er geschreven wordt. Dit hoef je maar één keer te doen, de instelling zit in
het databasebestand zelf:

```
sudo -u www-data sqlite3 /var/www/upmanager-api/database/database.sqlite "PRAGMA journal_mode=WAL;"
```

## Stap 7 — Een eigen PHP-FPM-pool

Alle pools draaien als `www-data`, dus dit scheidt de projecten niet qua bestanden. Wat het
wél doet: elk project krijgt zijn eigen processen, zijn eigen limieten en zijn eigen
foutenlog. Loopt het ene project vast op trage verzoeken, dan blijven de andere bereikbaar.

```
nano /etc/php/8.5/fpm/pool.d/upmanager.conf
```

```ini
[upmanager]
user = www-data
group = www-data

listen = /run/php/php8.5-fpm-upmanager.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 30s
pm.max_requests = 500

php_admin_value[error_log] = /var/log/php-fpm-upmanager.log
php_admin_flag[log_errors] = on
php_admin_value[expose_php] = off
```

```
systemctl restart php8.5-fpm
systemctl status php8.5-fpm
```

`ondemand` start alleen processen als er verkeer is. Met vijf gebruikers en een telefoon die
af en toe iets ophaalt is dat ruim voldoende, en het houdt geheugen vrij voor de projecten
die er straks bij komen.

Elk volgend project krijgt zijn eigen bestand hier, met een eigen naam tussen de haken en
een eigen socketpad.

## Stap 8 — Nginx voor dit project

```
nano /etc/nginx/sites-available/upmanager-api
```

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name autoapp.coenvink.com;

    root /var/www/upmanager-api/public;
    index index.php;

    charset utf-8;
    client_max_body_size 8M;

    access_log /var/log/nginx/upmanager-api.access.log;
    error_log  /var/log/nginx/upmanager-api.error.log;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.5-fpm-upmanager.sock;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }
}
```

```
ln -s /etc/nginx/sites-available/upmanager-api /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
```

Test nu of het werkt over gewoon HTTP. Laravel heeft een ingebouwd controlepunt op `/up`:

```
curl -i http://autoapp.coenvink.com/up
```

Krijg je een `200`, dan staat alles goed en kan het certificaat erop. Een `502` betekent
bijna altijd dat nginx de socket van PHP-FPM niet vindt: controleer of het pad in beide
bestanden precies gelijk is.

## Stap 9 — HTTPS met Certbot

```
apt install -y certbot python3-certbot-nginx
certbot --nginx -d autoapp.coenvink.com
```

Certbot vraagt om een e-mailadres (voor waarschuwingen als een certificaat dreigt te
verlopen), controleert via poort 80 of jij echt over dat domein gaat, haalt het certificaat
op en past je nginx-bestand meteen aan: hij voegt een `listen 443 ssl`-blok toe en zet een
doorverwijzing van HTTP naar HTTPS. Je hoeft zelf niets in dat bestand te typen.

Controleer daarna twee dingen:

```
curl -i https://autoapp.coenvink.com/up
certbot renew --dry-run
```

Die laatste doet een proefvernieuwing. Slaagt hij, dan weet je dat het over ruim twee
maanden vanzelf goed gaat. Certbot installeert namelijk een systemd-timer die twee keer per
dag kijkt of het certificaat vernieuwd moet worden:

```
systemctl list-timers | grep certbot
```

Een Let's Encrypt-certificaat is 90 dagen geldig en wordt rond dag 60 vernieuwd. Zolang
poort 80 open blijft en het DNS-record blijft kloppen, heb je er geen omkijken naar.

## Stap 10 — De scheduler laten draaien

De vaste dagen van Anja worden elke nacht om 03:00 klaargezet, maar alleen als de server
elke minuut `schedule:run` aanroept. Zonder deze stap werkt dat niet.

```
nano /etc/cron.d/upmanager
```

```
* * * * * www-data cd /var/www/upmanager-api && php artisan schedule:run >> /dev/null 2>&1
```

Let op de kolom `www-data`: in `/etc/cron.d` staat er na de tijd eerst een gebruikersnaam.
Dat is precies waarom deze vorm hier handiger is dan `crontab -e` — je ziet in één oogopslag
onder welke gebruiker het draait, en het bestand is van root.

Het bestand moet met een lege regel eindigen, anders slaat cron hem over. Controleren of
Laravel het ziet:

```
cd /var/www/upmanager-api && sudo -u www-data php artisan schedule:list
```

## Stap 11 — Gebruikers aanmaken en controleren

De database op de server is leeg. Maak de vijf gebruikers aan; elk commando toont de
persoonlijke `user_token` van vijf tekens die diegene in de app invult:

```
cd /var/www/upmanager-api
sudo -u www-data php artisan user:create Coen
sudo -u www-data php artisan user:create Thijs
sudo -u www-data php artisan user:create Joost
sudo -u www-data php artisan user:create Fred
sudo -u www-data php artisan user:create Anja
sudo -u www-data php artisan user:list
```

Test het inloggen van buitenaf, vanaf je eigen computer. In PowerShell is `curl` een alias
voor iets anders, dus tik `curl.exe`:

```
$ curl.exe -X POST https://autoapp.coenvink.com/api/token -H "Content-Type: application/json" -d "{\"user_token\":\"ABC12\",\"device_name\":\"test\"}"
```

Je krijgt een API-token terug. Probeer daarmee meteen een beschermd endpoint:

```
$ curl.exe https://autoapp.coenvink.com/api/ping -H "X-API-TOKEN: het-token-hierboven"
```

Ruim het testtoken daarna op met `DELETE /api/token` of laat het staan — het hoort bij het
apparaat "test" en doet verder niets.

## Stap 12 — De app naar de nieuwe server wijzen

In `UpManagerApp/.env` staat nu het adres in je eigen netwerk. Zet dat om:

```
EXPO_PUBLIC_API_URL=https://autoapp.coenvink.com
```

Dat adres wordt tijdens het bouwen ingebakken, dus je moet daarna opnieuw builden — Metro
herstarten is niet genoeg. Vanaf dat moment werkt de app ook buiten huis, wat het hele punt
van deze exercitie is.

## Stap 13 — Back-ups

De hele administratie zit in één SQLite-bestand. Dat is prettig, want een back-up is een
kopie van dat ene bestand — maar wel eentje die je moet regelen, want een VPS kan omvallen.

```
nano /usr/local/bin/backup-upmanager
```

```bash
#!/bin/bash
set -e
DOEL=/var/backups/upmanager
mkdir -p "$DOEL"
sqlite3 /var/www/upmanager-api/database/database.sqlite ".backup '$DOEL/database-$(date +%F).sqlite'"
find "$DOEL" -name 'database-*.sqlite' -mtime +30 -delete
```

```
chmod +x /usr/local/bin/backup-upmanager
nano /etc/cron.d/backup-upmanager
```

```
30 4 * * * root /usr/local/bin/backup-upmanager
```

Gebruik `sqlite3 .backup` en niet `cp`: dat eerste maakt een nette kopie, ook als er op dat
moment geschreven wordt.

Haal af en toe een kopie naar je eigen computer, want een back-up op dezelfde machine helpt
je niet als die machine weg is:

```
$ scp root@217.154.118.71:/var/backups/upmanager/database-*.sqlite .
```

## Stap 14 — Updates uitrollen

Maak een scriptje, dan is bijwerken straks één commando:

```
nano /var/www/upmanager-api/deploy.sh
```

```bash
#!/bin/bash
set -e
cd /var/www/upmanager-api

sudo -u www-data php artisan down || true
git pull origin main
composer install --no-dev --optimize-autoloader

# De code is van root, de drie schrijfbare mappen van www-data.
chown -R www-data:www-data storage bootstrap/cache database

sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan up

echo "Klaar."
```

```
chmod +x /var/www/upmanager-api/deploy.sh
```

Die `chown` halverwege is het vangnet: mocht er ooit een root-eigen bestand in `storage` of
`database` belanden, dan wordt dat bij de eerstvolgende deploy vanzelf rechtgezet.

Voortaan is een nieuwe versie uitrollen:

```
$ git push                          # op je eigen computer
/var/www/upmanager-api/deploy.sh    # op de server
```

Maak voor de zekerheid eerst een back-up (`/usr/local/bin/backup-upmanager`) als de update
migraties bevat die gegevens aanpassen.

## Stap 15 — Een tweede project erbij

Als je later nog iets op deze VPS zet, herhaal je alleen deze stappen met andere namen:

1. **Stap 0** — een DNS-record voor het nieuwe (sub)domein
2. **Stap 5** — een eigen deploy key, een eigen `Host`-blok in `/root/.ssh/config`, en klonen
   naar een eigen map onder `/var/www/`
3. **Stap 6** — klaarzetten en de rechten goed zetten
4. **Stap 7** — een nieuwe PHP-FPM-pool, met een eigen naam en een eigen socket
5. **Stap 8** — een nieuw nginx-bestand, met een eigen `server_name`
6. **Stap 9** — `certbot --nginx -d nieuwdomein.nl`

Firewall, Certbot zelf en de basisinstallatie blijven zoals ze zijn. Let alleen op het
geheugen: elke PHP-FPM-pool reserveert ruimte. Met `pm = ondemand` en `pm.max_children`
bescheiden ingesteld passen er makkelijk een stuk of vijf projecten op een kleine VPS.

## Als er iets misgaat

| Wat je ziet | Waar je kijkt |
| --- | --- |
| `502 Bad Gateway` | `/var/log/nginx/upmanager-api.error.log` — meestal een verkeerd socketpad of rechten op de socket |
| `500` met een lege pagina | `/var/www/upmanager-api/storage/logs/laravel.log` |
| `Permission denied` in `storage` of `database` | er is als root een bestand aangemaakt; draai `chown -R www-data:www-data storage bootstrap/cache database` |
| `attempt to write a readonly database` | dezelfde oorzaak, maar dan in de map `database/` |
| Wijziging in `.env` doet niets | `sudo -u www-data php artisan optimize` opnieuw draaien; de oude configuratie zit in cache |
| `403 Forbidden` | rechten op `/var/www/upmanager-api`; die map zelf moet `755` zijn |
| Certbot faalt | poort 80 dicht in `ufw`, of het AAAA-record wijst naar een adres waar nginx niet op luistert (zie stap 0) |
| Vaste dagen verschijnen niet | `/etc/cron.d/upmanager` ontbreekt of eindigt niet op een lege regel |

Handig om te onthouden:

```
tail -f /var/log/nginx/upmanager-api.error.log
tail -f /var/www/upmanager-api/storage/logs/laravel.log
systemctl status php8.5-fpm nginx
```

## Losse eindjes om aan te denken

* **De `user_token` is vijf tekens.** In je eigen netwerk viel dat mee, maar straks staat de
  API op het open internet. De limiet van vijf pogingen per minuut per IP houdt het
  hanteerbaar, maar houd `storage/logs/laravel.log` in de gaten als je rare dingen ziet.
* **`APP_DEBUG` staat op `false`.** Als je ooit iets debugt op de server: zet hem terug zodra
  je klaar bent.
* **De `.env` staat niet in Git.** Maak er een kopie van op een plek die je terugvindt, of
  noteer in elk geval de `APP_KEY` — zonder die sleutel zijn bestaande API-tokens onbruikbaar
  en moet iedereen opnieuw inloggen.
* **Alles draait als root of `www-data`.** Er is dus geen scheiding tussen projecten
  onderling. Zolang je er je eigen projecten op zet is dat geen probleem, maar zet er niets
  op dat je niet vertrouwt.
