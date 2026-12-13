# UpManagerAPI

Laravel-applicatie zonder frontend: alleen een JSON-API. Authenticatie werkt in twee stappen,
zodat de telefoon van de gebruiker maar één keer een code hoeft in te voeren.

1. De gebruiker heeft een persoonlijke **`user_token`** (die jij aanmaakt en doorgeeft).
2. De app wisselt die eenmalig in voor een **API-token** en bewaart dat op de telefoon.
3. Elk volgend verzoek stuurt dat API-token mee.

De API-tokens komen van [Laravel Sanctum](https://laravel.com/docs/sanctum): ze staan gehasht
in de database en kunnen per apparaat worden ingetrokken.

## Installatie

```bash
composer install
php artisan migrate
php artisan db:seed   # maakt de vijf vaste gebruikers aan
php artisan serve
```

De database is SQLite (`database/database.sqlite`); er is verder niets in te richten.

## Gebruikers beheren

De vijf vaste gebruikers (Coen, Thijs, Joost, Fred en Anja Vink) staan in
[DatabaseSeeder.php](database/seeders/DatabaseSeeder.php). Seeden kan zo vaak je wilt:
bestaande gebruikers houden hun `user_token`, ontbrekende worden aangemaakt.

```bash
php artisan db:seed                    # vaste gebruikers aanmaken / aanvullen
php artisan user:list                  # alle gebruikers + hun user_token
php artisan user:create "Jan Jansen"   # eenmalig iemand extra toevoegen
```

Er is geen registratie-endpoint; je deelt de `user_token` zelf met de betreffende persoon.

## Endpoints

### `POST /api/token` — user_token inwisselen (geen API-token nodig)

De `user_token` is een code van 5 tekens; hoofdletters, spaties en streepjes maken niet
uit (`7kdcg` en `7KDCG` werken allebei). Maximaal 5 pogingen per minuut per IP.

```http
POST /api/token
Content-Type: application/json
Accept: application/json

{ "user_token": "7KDCG", "device_name": "iphone-jan" }
```

`device_name` is optioneel (standaard `telefoon`). Een nieuwe aanvraag voor hetzelfde
apparaat vervangt het vorige token, zodat er niet eindeloos tokens blijven staan.

Antwoord `200`:

```json
{
  "api_token": "1|2P2jTQJMc...",
  "token_type": "Bearer",
  "user": { "id": 1, "name": "Jan Jansen" }
}
```

Bij een onbekende `user_token` volgt `401` met `{"message": "Onbekende user_token."}`,
bij een ontbrekende `user_token` een `422` met validatiefouten.

### Beschermde endpoints

Stuur het API-token mee als **`X-API-TOKEN: <token>`** of als
**`Authorization: Bearer <token>`** — beide werken. Zonder (of met een ongeldig) token
volgt `401`.

| Methode  | Route        | Doel                                              |
| -------- | ------------ | ------------------------------------------------- |
| `GET`    | `/api/me`    | Gegevens van de gebruiker bij het token           |
| `GET`    | `/api/ping`  | Voorbeeld-endpoint                                |
| `DELETE` | `/api/token` | Trekt het gebruikte API-token in (uitloggen)      |
| —        | `/api/reservations` | Reserveringen, zie hieronder             |
| `GET`    | `/api/achievements` | Prestaties met je eigen voortgang        |
| `GET`    | `/api/leaderboard`  | Klassement: de cijfers van iedereen      |
| `GET`    | `/api/users`        | Iedereen die de auto deelt               |
| —        | `/api/admin/*`      | Beheer, alleen met `is_admin`            |

Zet `Accept: application/json` op elk verzoek, anders kan Laravel bij een fout een
HTML-pagina terugsturen in plaats van JSON.

## Kleuren

Elke gebruiker heeft een eigen kleur, zodat je in de agenda meteen ziet van wie een
reservering is. Twee mensen kunnen niet dezelfde kleur hebben: `users.color` is uniek.
Zolang er nog niets gekozen is staat de kleur op `null`, en dan vraagt de app er bij het
inloggen om.

Het palet van acht kleuren staat in [app/Models/User.php](app/Models/User.php) als
`User::COLORS`. Alleen die kleuren worden geaccepteerd.

### `GET /api/colors`

Het hele palet, met per kleur of iemand anders die al heeft. Je eigen kleur staat niet als
bezet, zodat je hem kunt houden.

```json
[
  { "hex": "#C8384A", "name": "Rood", "taken": true },
  { "hex": "#C2650B", "name": "Oranje", "taken": false }
]
```

### `PUT /api/me/color`

```json
{ "color": "#2F7A46" }
```

Antwoordt met de bijgewerkte gebruiker. Is de kleur al van iemand anders, of staat hij niet
in het palet, dan volgt een `422`.

De kleur zit vanaf nu in elk gebruikersobject dat de API teruggeeft — bij `POST /api/token`,
bij `GET /api/me` en bij de `user` van een reservering:

```json
{ "id": 1, "name": "Coen", "color": "#2F7A46" }
```

## Reserveringen

Alle reservering-endpoints zitten achter het API-token. Iedereen ziet elkaars
reserveringen — het gaat immers om dezelfde auto — maar wijzigen en verwijderen mag
alleen de persoon die de reservering heeft gemaakt (anders `403`).

| Methode  | Route                      | Doel                                  |
| -------- | -------------------------- | ------------------------------------- |
| `GET`    | `/api/reservations`        | Alle reserveringen ophalen            |
| `POST`   | `/api/reservations`        | Reservering toevoegen                 |
| `GET`    | `/api/reservations/{id}`   | Eén reservering ophalen               |
| `PATCH`  | `/api/reservations/{id}`   | Reservering wijzigen                  |
| `DELETE` | `/api/reservations/{id}`   | Reservering verwijderen               |

Een reservering bestaat uit:

| Veld          | Type            | Verplicht | Toelichting                                              |
| ------------- | --------------- | --------- | -------------------------------------------------------- |
| `starts_at`   | datum + tijd    | ja        | Begin van de reservering                                 |
| `ends_at`     | datum + tijd    | ja        | Moet ná `starts_at` liggen                               |
| `urgency`     | `0` of `1`      | ja        | `1` = hard nodig, `0` = niet heel hard nodig             |
| `all_day`     | `true`/`false`  | ja        | Hele dag reserveren, zie hieronder                       |
| `description` | tekst of `null` | **nee**   | Bijvoorbeeld "naar Utrecht"; max 1000 tekens             |

Alleen `description` is optioneel; ontbreekt een van de andere velden, dan volgt een `422`
met de fouten per veld. De gebruiker hoef je niet mee te sturen: een reservering komt
automatisch op naam van degene bij wie het API-token hoort.

Tijden gaan in en uit als ISO-8601 met tijdzone (`2026-09-12T09:00:00+02:00`). Stuur je
`2026-09-12 09:00` zonder tijdzone, dan wordt dat gelezen als Nederlandse tijd — de
applicatie draait op `Europe/Amsterdam` (zie [config/app.php](config/app.php)).

### Hele dag reserveren

Zet `all_day` op `true` en stuur alleen datums mee. De API rekt de reservering op tot de
volledige dag: `starts_at` wordt `00:00:00` op de startdag, `ends_at` wordt `23:59:59` op
de einddag. Meerdere aaneengesloten dagen mogen ook — dan zijn het gewoon twee
verschillende datums.

```json
{ "starts_at": "2026-09-12", "ends_at": "2026-09-12", "urgency": 1, "all_day": true }
```

geeft `starts_at: 2026-09-12T00:00:00+02:00` en `ends_at: 2026-09-12T23:59:59+02:00`.

Stuur je bij `all_day: true` toch tijden mee, dan worden die overschreven. Bij
`all_day: false` moet `ends_at` echt ná `starts_at` liggen; bij `all_day: true` mag start-
en einddatum dezelfde dag zijn.

### `GET /api/reservations`

Alle reserveringen, oplopend op startdatum. Optioneel te beperken tot een periode met
`?from=2026-09-01&to=2026-09-30`; je krijgt dan alles wat die periode raakt.

```json
[
  {
    "id": 1,
    "starts_at": "2026-09-12T00:00:00+02:00",
    "ends_at": "2026-09-12T23:59:59+02:00",
    "description": "Verhuizen",
    "urgency": 1,
    "all_day": true,
    "user": { "id": 1, "name": "Coen Vink" }
  }
]
```

### `POST /api/reservations`

```json
{
  "starts_at": "2026-09-12 09:00",
  "ends_at": "2026-09-12 17:30",
  "urgency": 1,
  "all_day": false,
  "description": "Naar Utrecht"
}
```

Antwoordt met `201` en de reservering in de vorm hierboven.

### `GET /api/reservations/{id}`

Eén reservering. Iedere ingelogde gebruiker mag elke reservering opvragen.

### `PATCH /api/reservations/{id}`

Alleen de velden die je meestuurt worden aangepast; de rest blijft staan. Om alleen de
urgentie te wijzigen volstaat `{ "urgency": 0 }`. Zet je `all_day` op `true`, dan wordt de
bestaande periode meteen opgerekt tot hele dagen.

### `DELETE /api/reservations/{id}`

Annuleert de reservering en antwoordt met `{"message": "Reservering verwijderd."}`.

De regel wordt niet echt weggegooid maar gemerkt met `deleted_at` (Laravels soft deletes).
Uit `GET /api/reservations` is hij weg en voor de rest van de API bestaat hij niet meer;
alleen de prestaties voor annuleren kijken er nog naar. Wil je er echt vanaf, dan is dat
`forceDelete()`.

### Overlappende reserveringen

Twee reserveringen in dezelfde periode worden **niet** geblokkeerd — dat is bewust. De API
slaat ze allebei op; de app kleurt zo'n dag lichtrood in de agenda en laat via `urgency`
zien wie de auto harder nodig heeft.

Het zoeken naar overlap gebeurt dus in de app, niet hier. Bouw er geen controle op in de
API, ook niet als het "netter" lijkt.

## Kilometerstand

Eén auto, één teller: iedereen ziet dezelfde standen en iedereen mag er een doorgeven. Elke
doorgegeven stand blijft staan, zodat je later kunt zien hoe hij is opgelopen en wie hem
heeft ingevoerd.

| Methode  | Route                  | Doel                                          |
| -------- | ---------------------- | --------------------------------------------- |
| `GET`    | `/api/odometer`        | De standen, de nieuwste eerst                 |
| `POST`   | `/api/odometer`        | Een nieuwe stand doorgeven                    |
| `DELETE` | `/api/odometer/{id}`   | Een stand die je zélf hebt ingevoerd weghalen |

`GET` geeft er standaard tien; met `?limit=` (1 t/m 200) vraag je er meer op.

```json
[
  {
    "id": 12,
    "kilometers": 69985,
    "recorded_at": "2026-09-09T22:43:02+02:00",
    "user": { "id": 1, "name": "Coen", "color": "#2F7A46" }
  }
]
```

`POST` verwacht alleen `kilometers`: een geheel getal van 0 tot en met 999999. Zes cijfers,
want de teller gaat binnenkort over de 99.999 heen en moet daarna nog jaren mee.

### Omlaag kan niet

Een kilometerteller loopt niet terug, dus een lagere stand dan de vorige is bijna altijd een
vergissing. Die wordt geweigerd met een `422` die de vorige stand noemt. Dezelfde stand nog
eens doorgeven mag wel: dan is er simpelweg niet gereden.

Daarom is er ook een `DELETE`. Voer je één keer per ongeluk 700.000 in, dan zou elke
volgende kloppende stand geweigerd worden omdat hij lager is. Je kunt alleen je eigen
invoer weghalen; die van iemand anders levert een `403` op.

## Brandstof

Wie tankt, schiet het hele bedrag voor. Dat bedrag wordt verdeeld over de kilometers die
sinds de vorige tankbeurt zijn gereden, en van het saldo van de rijders afgehaald. Alles bij
elkaar opgeteld blijft het saldo van de hele familie dus altijd nul.

| Methode | Route       | Doel                                    |
| ------- | ----------- | --------------------------------------- |
| `GET`   | `/api/fuel` | Overzicht: kilometers, saldo, historie  |
| `POST`  | `/api/fuel` | Doorgeven dat je hebt getankt           |

Het rekenwerk staat in [app/Support/FuelLedger.php](app/Support/FuelLedger.php).

### Wie rijdt welke kilometers

Kilometers hangen aan de persoon die de **stand doorgeeft**. Staat de teller op 69.700 en
voer jij daarna 69.850 in, dan staan die 150 kilometer op jouw naam. De allereerste stand
is alleen het beginpunt en levert dus niemand kilometers op.

Dat is bewust simpel: er wordt niet bijgehouden wie er in de auto zat, alleen wie de teller
bijwerkt.

Je hoeft er niet aan te denken vóór je gaat tanken: bij een tankbeurt vraagt de app de stand
ook, en die kilometers komen dan op naam van degene die tankt.

### Waar "sinds de laatste tankbeurt" begint

Een tankbeurt onthoudt in `last_reading_id` de stand die er bij het tanken is ingevoerd.
Alles wat in de tijdlijn ná die stand komt, telt mee voor de vólgende afrekening.

"Na" betekent: een later `created_at`, en bij precies dezelfde seconde een hoger volgnummer.
Dat is dezelfde volgorde als waarin `FuelLedger::legs()` de standen zet; zie
`FuelLedger::positionOf()`.

Tot december 2026 ging dit alleen op volgnummer. Dat brak zodra een beheerder een stand met
terugwerkende kracht invoerde: die krijgt een hoog volgnummer maar hoort vooraan in de tijd,
en viel dan aan de verkeerde kant van de streep. Alleen het tijdstip is ook niet genoeg,
want dat is maar tot op de seconde nauwkeurig — vandaar het volgnummer als tiebreaker.

Er staat expres geen foreign key op `last_reading_id`. Wordt die stand later weggehaald, dan
neemt het moment van de tankbeurt zelf zijn plek in; die worden altijd samen opgeslagen.

### `POST /api/fuel`

```json
{ "amount_cents": 6000, "kilometers": 70015 }
```

Bedragen gaan in hele centen de deur in en uit, zodat er niets wegvalt in afrondingen.

**De kilometerstand hoort erbij en is verplicht.** Rijd je tweehonderd kilometer en ga je
daarna tanken zonder de stand door te geven, dan zouden die kilometers pas bij de vólgende
afrekening meetellen — en betaalde jij ze niet, maar de rest. Door de stand hier vast te
leggen komen ze op naam van degene die tankt en gaan ze meteen mee in deze verdeling.

De stand wordt als gewone kilometerstand opgeslagen en staat dus ook in
`GET /api/odometer`. Dezelfde regel geldt: lager dan de vorige stand levert een `422` op, en
dan wordt er niets aangemaakt — de stand niet en de tankbeurt niet.

Het antwoord is de tankbeurt met de verdeling erbij:

```json
{
  "id": 2, "amount_cents": 6000, "kilometers": 300,
  "at": "2026-09-09T22:58:55+02:00",
  "user": { "id": 1, "name": "Coen", "color": "#2F7A46" },
  "shares": [
    { "user": { "id": 1, "name": "Coen" }, "kilometers": 200, "amount_cents": 4000 },
    { "user": { "id": 5, "name": "Anja" }, "kilometers": 100, "amount_cents": 2000 }
  ]
}
```

### De verdeling ligt daarna vast

De `shares` worden bij het tanken opgeslagen en daarna niet meer herrekend. Haalt iemand later
een kilometerstand weg, dan verandert de afrekening van toen dus niet — anders zou het saldo
van iedereen met terugwerkende kracht kunnen schuiven.

Er is één uitzondering: een beheerder die een tankbeurt tússen twee bestaande zet (zie
"Beheer" verderop). Dan wordt de tankbeurt direct daarna opnieuw verdeeld. Het opslaan en
vervangen van een verdeling gebeurt op één plek, `FuelLedger::settle()`.

Delen die niet opgaan worden naar beneden afgerond, en de centen die dan overblijven gaan
naar wie er het dichtst bij een hele cent zat. De som komt zo altijd precies op het getankte
bedrag uit.

Heeft niemand gereden, dan valt er niets te verdelen en komt het hele bedrag op naam van
degene die tankte. Die krijgt het ook weer terug, dus per saldo verandert er niets; die
brandstof wordt bij de volgende afrekening meegenomen.

## Vaste dagen van Anja

Anja heeft de auto elke week van **maandag tot en met donderdag, 08:00–17:30**. Dat wordt
niet met de hand ingevoerd maar een maand vooruit klaargezet: in januari staat februari
klaar.

```bash
# De maand over een maand, zoals de planning hem draait
php artisan reservations:standing

# Een maand die je zelf kiest
php artisan reservations:standing --month=2026-10

# Iemand anders (voor als de afspraak ooit verhuist)
php artisan reservations:standing --user=Thijs --month=2026-10
```

De afspraak zelf staat als constanten bovenin
[ReserveStandingDays.php](app/Console/Commands/ReserveStandingDays.php): wie het is, welke
dagen, en van hoe laat tot hoe laat. Verandert er iets, dan hoeft het maar op één plek.

### Het zijn gewone reserveringen

Ze komen op naam van Anja in dezelfde tabel als alle andere, met de omschrijving
"Werken". Iedereen kan ze zien, Anja kan ze in de app annuleren, en ze tellen mee voor haar
prestaties.

**Een afgezegde vaste dag komt niet terug.** Het commando kijkt ook naar geannuleerde
reserveringen (`withTrashed()`), dus zegt Anja een dinsdag af, dan blijft die weg — ook als
de planning die nacht weer draait. Zonder die controle zou afzeggen zinloos zijn.

Twee keer draaien maakt niets dubbel: een dag die al geregeld is, wordt overgeslagen.

### Hoe vaak het draait

Elke nacht om 03:00, niet één keer per maand. Het commando is onschadelijk als er niets te
doen is, en zo wordt een gemiste nacht (of een server die een week uit stond) de nacht erna
vanzelf rechtgezet. Bij één keer per maand zou zo'n gemiste beurt een hele maand zonder
vaste dagen opleveren zonder dat iemand het merkt.

De planning staat in [routes/console.php](routes/console.php). Wat er klaarstaat zie je met:

```bash
php artisan schedule:list
```

## Bij het uitrollen

De planning draait alleen als de server elke minuut `schedule:run` aanroept. **Zonder deze
regel gebeurt er niets** en staan Anja's vaste dagen er op een dag niet meer.

Zet dit in de crontab van de gebruiker die de applicatie draait (`crontab -e`):

```cron
* * * * * cd /pad/naar/UpManagerAPI && php artisan schedule:run >> /dev/null 2>&1
```

Elke minuut is goed: Laravel kijkt zelf of er op dat moment iets te doen is. Op Windows
gaat hetzelfde via de Taakplanner, met een taak die elke minuut `php artisan schedule:run`
in de projectmap start.

Vergeet bij een nieuwe omgeving ook `php artisan migrate --force` niet, en draai daarna
één keer met de hand `php artisan reservations:standing` zodat de eerstvolgende maand
meteen klaarstaat in plaats van pas na de eerste nacht.

## Prestaties

Wie veel reserveert, verdient iets. De prestaties staan als vaste lijst in
[app/Support/Achievements.php](app/Support/Achievements.php) en worden bij elk verzoek
opnieuw uitgerekend uit je reserveringen — er wordt dus niets over bewaard in de database.

Er zijn drie dingen waar een prestatie op kan rekenen:

| `metric`       | Wat het meet                                                     |
| -------------- | ---------------------------------------------------------------- |
| `count`        | Hoeveel reserveringen je nu hebt staan                           |
| `longest`      | Je langste reservering aan één stuk, in uren                     |
| `total`        | Al je reserveringen bij elkaar opgeteld, in uren                 |
| `cancelled`    | Hoeveel reserveringen je hebt geannuleerd                        |
| `sunday_hours` | De uren die op een zondag vallen                                 |
| `week_streak`  | De langste reeks weken achter elkaar waarin je iets had staan    |
| `months`       | In hoeveel van de twaalf maanden je ooit hebt gereserveerd       |
| `conflict`     | Hoe vaak je reservering overlapte met die van iemand anders      |
| `kilometers`   | De kilometers die jij hebt geregistreerd                         |
| `fuel_ups`     | Hoe vaak je hebt getankt                                         |
| `fuel_total`   | Wat je bij elkaar aan brandstof hebt betaald                     |
| `biggest_fuel_up` | Je duurste losse tankbeurt                                    |
| `credit`       | Het hoogste bedrag dat je ooit tegoed had                        |
| `debt`         | Het hoogste bedrag dat je ooit schuldig was                      |

`credit` en `debt` zijn bijzonder. Een saldo gaat op en neer, dus daar telt hoe ver het ooit
is uitgeslagen: loop je een tegoed later weer in, dan blijft die prestatie gewoon staan.

De tellers uit `TIME_METRICS` rekenen in seconden en die uit `MONEY_METRICS` in centen,
terwijl de `target` in de lijst gewoon in uren en hele euro's staat. Dat omrekenen gebeurt
in `forUser()`, en de app krijgt de stand ook in uren en euro's terug.

Daarnaast is er een hele reeks tellers voor een bepaald **soort** reservering: eentje die
vóór 07:00 begint, eentje die je meer dan 30 dagen vooruit vastlegt, eentje op 25 december,
enzovoort. Die staan als kleine functies bij elkaar in `Achievements::kinds()`; een nieuwe
toevoegen is één regel daar plus één regel in `ALL`.

Hele-dagreserveringen doen niet mee aan de tijdstipprestaties. Die beginnen altijd om
00:00, en dan zou "vóór 07:00 beginnen" niets voorstellen.

Bij `count` telt elke reservering mee, ook die nog in de toekomst ligt: het gaat om
reserveren, niet om rijden. Wat je annuleert telt niet meer mee voor `count`, `longest` en
`total` — maar wel voor `cancelled`, dus je stand loopt niet zomaar leeg.

### `GET /api/achievements`

```json
[
  {
    "id": "reservations_10",
    "group": "Reserveringen",
    "name": "Warmgedraaid",
    "description": "Tien reserveringen op je naam.",
    "unit": "reserveringen",
    "progress": 8,
    "target": 10,
    "unlocked": false,
    "unlocked_at": null
  }
]
```

`group` is het kopje waaronder de app de prestatie zet; de lijst komt al in de goede
volgorde binnen. Het icoon en de kleur bepaalt de app zelf aan de hand van de `id`, want
dat is vormgeving en geen gegeven.

`unlocked_at` is het moment waarop je de prestatie haalde, of `null` als je hem nog niet
hebt.

### Wanneer je een prestatie haalde

Daar staat niets over in de database. `Achievements::timelines()` maakt per soort prestatie
een lijstje van je reserveringen op volgorde van aanmaken, met de stand zoals die op dat
moment was. De stand van nu is de laatste stap, en de datum is de eerste stap die over de
drempel komt.

Dat heeft twee prettige gevolgen: prestaties die je al had voor deze functie bestond
krijgen alsnog de juiste datum, en er valt niets uit de pas te lopen. De datum van een
annulering komt uit `deleted_at`, dus dat is echt het moment waarop je afzegde.

Eén hoekje is bij benadering: rek je een oude reservering later op, dan hoort die langere
duur bij het moment waarop je hem aanmaakte, niet bij het moment waarop je hem verlengde.

Bij "Botsing" ligt het net anders: een botsing bestaat pas als allebei de reserveringen er
zijn, dus het moment is de láátste van de twee. Boekt iemand anders over die van jou heen,
dan is dat dus hún moment.

Omdat de datum van een prestatie het moment van reserveren is (en niet de dag zelf), springt
"Kerstrit" aan zodra je die reservering maakt. Dat is met opzet: de app kan er dan meteen een
felicitatie overheen gooien.

### Een prestatie toevoegen

Zet een regel bij in `Achievements::ALL` en geef in de app een icoon en kleur op bij die
`id` in `src/achievements.ts`. Staat er nog geen plaatje bij, dan valt de app terug op een
grijze beker, dus stuk gaat er niets.

`above` bepaalt hoe streng de drempel is: `true` betekent "meer dan" (24 uur precies is dan
nog niet genoeg), `false` betekent "of langer" (precies een week telt dan wel).

### Hele dagen en die ene seconde

Een hele-dagreservering loopt tot 23:59:59. Zeven van die dagen zijn samen 167 uur en 59
minuten, en dan haal je "een week of langer" net niet. Daarom telt
`Reservation::durationInSeconds()` bij een hele dag die laatste seconde mee, zodat zeven
hele dagen ook echt 168 uur is.

Uren worden **naar beneden** afgerond op één decimaal, zodat de app nooit "24 van de 24
uur" laat zien bij een prestatie die je net nog niet hebt.

## Beheer: standen en tankbeurten voor een ander invoeren

Niet iedereen geeft zijn stand door. Rijdt Thijs en meldt hij niets, dan komen zijn
kilometers bij de volgende die wél een stand invoert — en betaalt die ook zijn brandstof.
Een beheerder kan dat achteraf rechtzetten.

Beheerder ben je als `users.is_admin` aan staat. Dat zet je zo:

```bash
php artisan user:admin Coen       # en met --af haal je het weer weg
```

| Methode  | Route                    | Doel                                        |
| -------- | ------------------------ | ------------------------------------------- |
| `POST`   | `/api/admin/odometer`    | Een stand invoeren op naam van iemand anders |
| `DELETE` | `/api/admin/odometer/{id}` | Een stand van wie dan ook weghalen         |
| `POST`   | `/api/admin/fuel`        | Een tankbeurt invoeren op naam van iemand anders |
| `PATCH`  | `/api/admin/fuel/{id}`   | Een bestaande tankbeurt op naam van een ander zetten |

Alles onder `/api/admin` loopt door `EnsureUserIsAdmin`. De app verbergt het tabblad al voor
wie geen beheerder is, maar dat is niets waard zonder deze controle: wie een API-token heeft,
kan het verzoek ook met de hand sturen.

```json
{
  "user_id": 3,
  "kilometers": 60233,
  "recorded_at": "2026-10-02 12:00"
}
```

`recorded_at` is optioneel; laat je het weg, dan is het nu.

### Waarom dit een apart endpoint is

De gewone route `POST /api/odometer` blijft wat hij was: een stand op jouw eigen naam, van
nu, en nooit lager dan de laatste. Dat is de juiste strengheid voor dagelijks gebruik.

Hier mag een stand ertússen. Dat vraagt om een andere controle, want
`OdometerReading::ensureNotBelowPrevious()` kijkt alleen naar de laatste stand. In plaats
daarvan draait `ensureFitsAt()`, die aan twee kanten kijkt: niet lager dan de stand ervoor en
niet hoger dan de stand erna. Zonder die tweede helft levert een stand van tussendoor bij
`FuelLedger::legs()` een rit van nul kilometer op, en gaat de brandstofverdeling stilletjes
scheef — precies het soort fout dat niemand opmerkt.

### `created_at` is de volgorde

Een stand uit het verleden krijgt zijn `created_at` op het opgegeven moment gezet, en niet op
nu. Dat is geen slordigheid maar de kern van de zaak: zowel de historie als
`FuelLedger::legs()` sorteert op `created_at`. Zou de stand gewoon achteraan belanden, dan
klopt de volgorde niet meer en worden de kilometers aan de verkeerde persoon toegerekend.

Rekenvoorbeeld uit `AdminOdometerTest`: Anja zet 60.178 op 1 oktober, Joost 60.354 op
3 oktober. Komt Thijs' 60.233 daar met de datum van 2 oktober tussen, dan rijdt Thijs 55
kilometer en Joost 121. Zonder die tussenstap had Joost alle 176 op zijn naam gekregen.

### `POST /api/admin/fuel`

Tankt iemand en vergeet hij het door te geven, dan krijgt hij zijn geld niet terug. Een
beheerder voert de tankbeurt dan achteraf in:

```json
{
  "user_id": 3,
  "amount_cents": 4560,
  "kilometers": 60150,
  "recorded_at": "2026-11-03 18:00"
}
```

Net als bij `POST /api/fuel` hoort de kilometerstand erbij. Die wordt als stand op naam van
degene die tankte opgeslagen, op hetzelfde moment, en moet met `ensureFitsAt()` tussen de
standen ervoor en erna passen. Past hij niet, dan komt er niets bij: geen stand en geen
tankbeurt. `recorded_at` is optioneel; zonder is het een tankbeurt van nu. Het antwoord is
de tankbeurt met verdeling, net als bij de gewone route.

**De tankbeurt erna wordt opnieuw verdeeld.** Een tankbeurt ertussen knipt de periode van
de volgende tankbeurt in tweeën. Bleef die volgende zoals hij was, dan zouden de kilometers
van vóór de nieuwe tankbeurt twee keer betaald worden. `AdminFuelController` verdeelt die
volgende daarom opnieuw over alleen de kilometers die nog bij hem horen. Het bedrag en wie
er betaalde blijven staan, en tankbeurten dáárna veranderen niet: hun begin- en eindpunt
blijft hetzelfde.

Rekenvoorbeeld uit `AdminFuelTest`: Thijs rijdt 60.000 → 60.100, Anja tot 60.300, en Joost
tankt bij 60.400 voor € 60 — eerst verdeeld over alle 400 km. Daarna voert de beheerder in
dat Thijs al bij 60.150 voor € 20 had getankt. Die € 20 is helemaal van Thijs (150 km), en
de € 60 van Joost gaat nu over 250 km: Anja € 36, Joost € 24.

### `PATCH /api/admin/fuel/{id}`

Voor als Joost een tankbeurt invoerde terwijl Thijs betaalde:

```json
{ "user_id": 3 }
```

**Alleen wie betaalde verandert.** Dat is een bewuste keuze van Coen. De kilometerstand bij
het tanken blijft van wie hem invoerde, en de verdeling (`shares`) blijft zoals hij was. Per
saldo schuift dus alleen het voorgeschoten bedrag van de een naar de ander.

Eén uitzondering: had niemand gereden (`kilometers` is 0), dan stond het hele bedrag als
deel op naam van de betaler (zie "De verdeling ligt daarna vast"). Dat deel verhuist mee,
anders zou de oude betaler een schuld overhouden voor brandstof die hij niet betaalde.

Een ingevoerde tankbeurt weghalen kan (nog) niet. Ga je de fout in, dan is dat op dit moment
handwerk in de database.

## Klassement

Waar `/api/achievements` alleen over jou gaat, laat `/api/leaderboard` zien hoe iedereen
ervoor staat. Dat is bewust: het gaat om één auto die je samen deelt, dus die cijfers zijn
van iedereen.

```
GET /api/leaderboard
```

```json
{
  "entries": [
    {
      "user": { "id": 1, "name": "Coen", "color": "#2B5FA8" },
      "kilometers": 1240,
      "fuelled_cents": 15275,
      "reservations": 12
    }
  ]
}
```

| Veld            | Wat het is                                                         |
| --------------- | ------------------------------------------------------------------ |
| `kilometers`    | Alle kilometers op zijn of haar naam, over de hele historie         |
| `fuelled_cents` | Alles bij elkaar opgeteld wat diegene ooit heeft getankt, in centen |
| `reservations`  | Reserveringen die nog staan; geannuleerde tellen niet mee           |

Twee dingen die je moet weten als je hier iets aan verandert:

**De volgorde is die van de gebruikers zelf, niet van hoog naar laag.** Er zijn drie
ranglijsten met elk een eigen winnaar, dus één sortering zou toch niet kloppen. De app zet
ze per lijst op volgorde.

**De kilometers komen uit `FuelLedger::kilometersSince(0)`** en niet uit een eigen
berekening. Dat is dezelfde verdeling als op de brandstofpagina: kilometers hangen aan de
persoon die de stand doorgeeft, en de allereerste stand is alleen het beginpunt. Zou je het
hier anders uitrekenen, dan kloppen het klassement en de brandstofpagina niet meer met
elkaar, en dat is precies het soort verschil waar iemand een avond naar gaat zoeken.

## Eigen endpoints toevoegen

In [routes/api.php](routes/api.php), binnen de `auth:sanctum`-groep. De ingelogde
gebruiker haal je op met `$request->user()`.

## Tests

```bash
php artisan test
```

## Waar wat staat

| Bestand                                                                              | Doel                                                    |
| ------------------------------------------------------------------------------------ | ------------------------------------------------------- |
| [routes/api.php](routes/api.php)                                                     | Alle routes                                             |
| [app/Http/Controllers/Api/TokenController.php](app/Http/Controllers/Api/TokenController.php) | Inwisselen, opvragen en intrekken van tokens     |
| [app/Models/User.php](app/Models/User.php)                                           | Gebruiker + genereren van een `user_token`              |
| [app/Providers/AppServiceProvider.php](app/Providers/AppServiceProvider.php)         | Laat Sanctum ook de `X-API-TOKEN`-header accepteren     |
| [app/Http/Controllers/Api/ReservationController.php](app/Http/Controllers/Api/ReservationController.php) | Reserveringen aanmaken, tonen, wijzigen, verwijderen |
| [app/Models/Reservation.php](app/Models/Reservation.php)                             | Reservering + urgentie                                  |
| [app/Models/OdometerReading.php](app/Models/OdometerReading.php)                     | Eén doorgegeven kilometerstand                          |
| [app/Support/FuelLedger.php](app/Support/FuelLedger.php)                             | Kilometers per persoon, de verdeling en het saldo       |
| [app/Support/Achievements.php](app/Support/Achievements.php)                         | De prestaties en de rekensom eronder                    |
| [app/Http/Controllers/Api/LeaderboardController.php](app/Http/Controllers/Api/LeaderboardController.php) | Het klassement: ieders kilometers, getankte bedrag en reserveringen |
| [app/Http/Controllers/Api/AdminOdometerController.php](app/Http/Controllers/Api/AdminOdometerController.php) | Standen invoeren en weghalen voor een ander |
| [app/Http/Middleware/EnsureUserIsAdmin.php](app/Http/Middleware/EnsureUserIsAdmin.php) | Laat alleen een beheerder door op `/api/admin` |
| [app/Console/Commands/](app/Console/Commands/)                                        | `user:create`, `user:list`, `user:admin` en `reservations:standing` |
| [routes/console.php](routes/console.php)                                             | De planning: wanneer `reservations:standing` draait     |

## Let op

De `user_token` is kort (5 tekens uit een alfabet van 32, dus ruim 33 miljoen combinaties)
zodat iemand hem kan overtypen. Dat is bewust: raden wordt tegengehouden door de limiet van
5 pogingen per minuut per IP op `/api/token`. Het API-token dat daarna op de telefoon staat
is wel lang en willekeurig, en staat gehasht in de database.

Wil je het strenger, dan zijn dit de knoppen:

- de code langer maken via `User::USER_TOKEN_LENGTH`;
- de limiet verlagen in [routes/api.php](routes/api.php);
- een hash van de `user_token` opslaan en op die hash zoeken in `TokenController::store()`.

De `user_token` staat nu in leesbare vorm in de database, zodat je hem via `user:list` kunt
terugvinden en opnieuw kunt doorgeven. Serveer de API over HTTPS en bewaar
`database/database.sqlite` goed.
