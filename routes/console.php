<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Anja heeft de auto elke week van maandag tot en met donderdag tussen 08:00 en
| 17:30. Dat wordt telkens een maand vooruit vastgelegd, dus in januari staat
| februari klaar.
|
| Dit draait elke nacht en niet één keer per maand. Het commando maakt niets
| dubbel aan, dus een tweede keer draaien kost niets — en mist de server een
| nacht (of staat hij een week uit), dan wordt het de nacht erna vanzelf weer
| rechtgezet. Bij één keer per maand zou zo'n gemiste beurt een maand zonder
| vaste dagen opleveren, zonder dat iemand het merkt.
|
| Let op: hiervoor moet `php artisan schedule:run` elke minuut draaien op de
| server. Zie het kopje "Bij het uitrollen" in de README.
*/
Schedule::command('reservations:standing')->dailyAt('03:00');
