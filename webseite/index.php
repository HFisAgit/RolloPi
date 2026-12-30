#https://github.com/JunusErgin/php-kontaktbuch/tree/6bfee1b36af1daf4229a1a10dc73f2c93d33a45b
<?php
# === Monolog Logging Setup ===
# Autoloader einbinden (nach Composer-Installation vorhanden)
# Try common vendor locations and provide a lightweight fallback logger if Monolog is not available.
$autoload_found = false;
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    $autoload_found = true;
} elseif (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $autoload_found = true;
}

if ($autoload_found && class_exists('Monolog\\Logger')) {
    # Logger initialisieren (Syslog-Handler) using fully-qualified class names
    $log = new \Monolog\Logger('webseite');
    $log->pushHandler(new \Monolog\Handler\SyslogHandler('webseite', LOG_USER, \Monolog\Logger::INFO));
} else {
    # Fallback logger: einfache wrapper-Objekt mit info/error Methoden
    $log = new class {
        public function info($msg, $context = []) {
            error_log("INFO: $msg " . json_encode($context));
        }
        public function error($msg, $context = []) {
            error_log("ERROR: $msg " . json_encode($context));
        }
    };
    $log->info('Monolog nicht gefunden, verwende Fallback-Logger');
}

# Beispiel-Logeintrag (wird bei jedem Seitenaufruf geschrieben)
$log->info('index.php aufgerufen', [
    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
]);

# Lade Hardware-Konfiguration zu Beginn
$path_to_hardware_config = "/var/www/html/hardware_config_Brentanoweg.json";
# $path_to_hardware_config = "/var/www/html/hardware_config_AmLohrein.json";
$house_name = 'Brentanoweg';
$house_number = '8';
if (file_exists($path_to_hardware_config)) {
    $hardware_text = file_get_contents($path_to_hardware_config, true);
    $hardware_config = json_decode($hardware_text, true);
    if ($hardware_config) {
        $house_name = $hardware_config['house_name'] ?? 'Brentanoweg';
        $house_number = $hardware_config['house_number'] ?? '8';
    }
}

function ensure_parent_directory_exists($path) {
    $directory = dirname($path);
    if ($directory !== '' && !is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }
}

function apply_missing_ramdisk_defaults(&$rules, &$suntimes, &$tempvals, &$lightvals) {
    $rules = is_array($rules) ? $rules : [];
    $suntimes = is_array($suntimes) ? $suntimes : [];
    $tempvals = is_array($tempvals) ? $tempvals : [];
    $lightvals = is_array($lightvals) ? $lightvals : [];

    $rules = array_replace_recursive([
        'morgens' => [
            'early' => '06:00:00',
            'late' => '08:00:00',
            'sonnenwinkel' => -6,
        ],
        'abends' => [
            'early' => '19:00:00',
            'late' => '21:00:00',
            'sonnenwinkel_strasse' => -6,
            'sonnenwinkel_garten' => -0.833,
        ],
        'sonne' => [
            'ein' => 'false',
            'runter' => '20:00:00',
            'hoch' => '07:00:00',
        ],
        'luftreduziert' => 'false',
    ], $rules);

    $suntimes = array_replace_recursive([
        'sunrise' => 'n/a',
        'sunset' => 'n/a',
    ], $suntimes);

    $tempvals = array_replace_recursive([
        'sensor1' => ['temperature' => null],
        'sensor2' => ['temperature' => null],
    ], $tempvals);

    $lightvals = array_replace_recursive([
        'raw' => null,
        'voltage' => null,
    ], $lightvals);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gowun+Dodum&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">

</head>

<body>
    # Kopfzeile
    <div class="menubar">
        <h1>Haussteuerung</h1>

        <div class="myname">
            <div class="avatar"><?php echo htmlspecialchars($house_number); ?></div><?php echo htmlspecialchars($house_name); ?>
        </div>
    </div>


    <div class="main">
        # Hauptmenue
        <div class="menu">
            <a href="index.php?page=start"><img src="img/home.svg"> Start</a>
            <a href="index.php?page=rollaeden"><img src="img/book.svg"> Rolläden</a>
            <a href="index.php?page=luefter"><img src="img/add.svg"> Lüfter</a>
            <a href="index.php?page=editRules"><img src="img/book.svg"> Regeln</a>
            <a href="index.php?page=legal"><img src="img/legal.svg"> Impressum</a>
        </div>

        # Hauptbereich
        <div class="content">

            <?php
            $headline = 'Herzlich willkommen';
            $rules = [];
            $suntimes = [];
            $tempvals = [];
            $lightvals = [];
            $luefter = [];
            $rollaeden = [];
            $path_to_regeln = "/home/pi/RolloPi/ramdisk/regeln.json";
            $path_to_reloadRegeln = '/home/pi/RolloPi/ramdisk/reloadRegeln.txt';
            $path_to_rolladiono = "cd /home/pi/RolloPi && /home/pi/RolloPi/.venv/bin/python -m drivers.Rolladoino";
            $path_to_suntimes = "/home/pi/RolloPi/ramdisk/suntimes.json";
            $path_to_temperaturVals = "/home/pi/RolloPi/ramdisk/temperatures.json";
            $path_to_lightVals = "/home/pi/RolloPi/ramdisk/light.json";

            # lade Rolladen-Konfiguration aus der bereits geladenen Hardware-Config
            if (isset($hardware_config) && isset($hardware_config['rollaeden'])) {
                $rollaeden = $hardware_config['rollaeden'];
            }

            ########################################################################

            # lade suntimes aus Datei
            if (file_exists($path_to_suntimes)) {
                $textsun = file_get_contents($path_to_suntimes, true);
                $suntimes = json_decode($textsun, true);
            }
            else {
                $log->error('Suntimes Datei nicht gefunden: ' . $path_to_suntimes);
            }

            # lade Temperaturwerte aus Datei
            if (file_exists($path_to_temperaturVals)) {
                $texttemp = file_get_contents($path_to_temperaturVals, true);
                $tempvals = json_decode($texttemp, true);
                if ($tempvals === null) {
                    $log->error('Temperaturwerte konnten nicht geparst werden', ['path' => $path_to_temperaturVals, 'json' => $texttemp]);
                    $tempvals = [];
                }
            } else {
                $log->error('Temperaturwerte Datei nicht gefunden: ' . $path_to_temperaturVals);
                $tempvals = [];
            }

            # lade Regeln aus Datei
            if (file_exists($path_to_regeln)) {
                $text = file_get_contents($path_to_regeln, true);
                $rules = json_decode($text, true);
            }
            else {
                $log->error('Regeln Datei nicht gefunden: ' . $path_to_regeln);
            }

            apply_missing_ramdisk_defaults($rules, $suntimes, $tempvals, $lightvals);

            # Speichere neue Regeln falls nötig
            if (isset($_POST['morningearly'])) {
                if (($timestamp = strtotime($_POST['morningearly'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['morgens']['early'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['morninglate'])) {
                if (($timestamp = strtotime($_POST['morninglate'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['morgens']['late'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['eveningearly'])) {
                if (($timestamp = strtotime($_POST['eveningearly'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['abends']['early'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['eveninglate'])) {
                if (($timestamp = strtotime($_POST['eveninglate'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['abends']['late'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['Sonne'])) {
                if ($_POST['Sonne'] == "True" || $_POST['Sonne'] == "true") {
                    echo "Jetzt speichern!";
                    $rules['sonne']['ein'] = "true";
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else if ($_POST['Sonne'] == "False" || $_POST['Sonne'] == "false") {
                    echo "Jetzt speichern!";
                    $rules['sonne']['ein'] = "false";
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else {
                    echo 'ERROR kein gültiger boolscher Ausdruck!';
                }
            }
            if (isset($_POST['SonneRunter'])) {
                if (($timestamp = strtotime($_POST['SonneRunter'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['sonne']['runter'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['SonneHoch'])) {
                if (($timestamp = strtotime($_POST['SonneHoch'])) === false) {
                    echo "ERROR die Zeit hat das falsche Format.";
                } else {
                    echo "Jetzt speichern!";
                    $rules['sonne']['hoch'] = date('G:i:s', $timestamp);
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                }
            }
            if (isset($_POST['LuftReduzieren'])) {
                if ($_POST['LuftReduzieren'] == "True" || $_POST['LuftReduzieren'] == "true") {
                    echo "Jetzt speichern!";
                    $rules['luftreduziert'] = "true";
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else if ($_POST['LuftReduzieren'] == "False" || $_POST['LuftReduzieren'] == "false") {
                    echo "Jetzt speichern!";
                    $rules['luftreduziert'] = "false";
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else {
                    echo 'ERROR kein gültiger boolscher Ausdruck!';
                }
            }            if (isset($_POST['sonnenwinkelMorgens'])) {
                $winkel = floatval($_POST['sonnenwinkelMorgens']);
                if ($winkel >= -18 && $winkel <= 10) {
                    echo "Jetzt speichern!";
                    $rules['morgens']['sonnenwinkel'] = $winkel;
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else {
                    echo "ERROR: Winkel muss zwischen -18 und 10 liegen.";
                }
            }
            if (isset($_POST['sonnenwinkelStrasse'])) {
                $winkel = floatval($_POST['sonnenwinkelStrasse']);
                if ($winkel >= -18 && $winkel <= 10) {
                    echo "Jetzt speichern!";
                    $rules['abends']['sonnenwinkel_strasse'] = $winkel;
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else {
                    echo "ERROR: Winkel muss zwischen -18 und 10 liegen.";
                }
            }
            if (isset($_POST['sonnenwinkelGarten'])) {
                $winkel = floatval($_POST['sonnenwinkelGarten']);
                if ($winkel >= -18 && $winkel <= 10) {
                    echo "Jetzt speichern!";
                    $rules['abends']['sonnenwinkel_garten'] = $winkel;
                    ensure_parent_directory_exists($path_to_regeln);
                    file_put_contents($path_to_regeln, json_encode($rules, JSON_PRETTY_PRINT));
                    ensure_parent_directory_exists($path_to_reloadRegeln);
                    file_put_contents($path_to_reloadRegeln, "true");
                } else {
                    echo "ERROR: Winkel muss zwischen -18 und 10 liegen.";
                }
            }
            #############################################################################################


            # Überschrift der Seiten
            if ($_GET['page'] == 'start') {
                $headline = 'Haussteuerung';
            }

            if ($_GET['page'] == 'rollaeden') {
                $headline = 'Rolläden';
            }

            if ($_GET['page'] == 'editRules') {
                $headline = 'Regeln hinzufügen';
            }

            if ($_GET['page'] == 'legal') {
                $headline = 'Impressum';
            }

            # Überschrift tatsächlich anzeigen
            echo '<h1>' . $headline . '</h1>';

            # Lade Licht-Sensor Werte
            if (file_exists($path_to_lightVals)) {
                $textlight = file_get_contents($path_to_lightVals, true);
                $lightvals = json_decode($textlight, true);
                if ($lightvals === null) {
                    $log->error('Lightwerte konnten nicht geparst werden', ['path' => $path_to_lightVals, 'json' => $textlight]);
                    $lightvals = [];
                }
            } else {
                $log->error('Lightwerte Datei nicht gefunden: ' . $path_to_lightVals);
                $lightvals = [];
            }

            apply_missing_ramdisk_defaults($rules, $suntimes, $tempvals, $lightvals);

            # Zeige Temperatur- und Lichtwerte (falls vorhanden)
            echo "<div class='card'>";
            if (isset($tempvals['sensor1']['temperature'])) {
                $t1 = htmlspecialchars((string)$tempvals['sensor1']['temperature']);
                echo "Temperatur 1: $t1 °C<br>";
            }
            if (isset($tempvals['sensor2']['temperature'])) {
                $t2 = htmlspecialchars((string)$tempvals['sensor2']['temperature']);
                echo "Temperatur 2: $t2 °C<br>";
            }
            if (isset($lightvals['raw'])) {
                $lr = htmlspecialchars((string)$lightvals['raw']);
                $lv = isset($lightvals['voltage']) ? htmlspecialchars((string)$lightvals['voltage']) : 'n/a';
                echo "Licht (ADC raw): $lr, Spannung: $lv V";
            }
            echo "</div>";

            ######################################################################################################
            # ************************************************************************************************** #
            ######################################################################################################

            # Hier kommt der Inhalt der Seiten

            # Seite zum Rolläden fahren - unsichtbar nur für aktion
            if ($_GET['page'] == 'fahreshutter') {
                $deviceName = $_GET['device'] ?? '';
                $richtung = null;
                $devicesToControl = [];

                if (($_GET['richtung'] ?? '') == 'runter') {
                    $richtung = 'CMD_Rolladen_Runter';
                } else if (($_GET['richtung'] ?? '') == 'hoch') {
                    $richtung = 'CMD_Rolladen_Hoch';
                } else if (($_GET['richtung'] ?? '') == 'stop') {
                    $richtung = 'CMD_Rolladen_Stop';
                }

                if ($deviceName === 'all') {
                    foreach ($rollaeden as $row) {
                        if (!empty($row['i2c']) && isset($row['i2cchannel'])) {
                            $devicesToControl[] = [
                                'name' => $row['name'] ?? 'unbekannt',
                                'address' => $row['i2c'],
                                'i2cchannel' => $row['i2cchannel'],
                            ];
                        }
                    }
                } else {
                    $deviceId = null;
                    $i2cchannel = null;

                    // Find device in loaded rollaeden config
                    foreach ($rollaeden as $row) {
                        if ($row['name'] == $deviceName) {
                            $deviceId = $row['i2c'] ?? null;
                            $i2cchannel = $row['i2cchannel'] ?? null;
                            break;
                        }
                    }

                    // Fallback to old hard-coded mapping for backward compatibility if i2c not found in config
                    if (!$deviceId) {
                        if ($deviceName == 'Küche') {
                            $deviceId = '0x0D';
                            $i2cchannel = 0;
                        } else if ($deviceName == 'WC') {
                            $deviceId = '0x0F';
                            $i2cchannel = 0;
                        } else if ($deviceName == 'Terrasse') {
                            $deviceId = '0x0b';
                            $i2cchannel = 0;
                        } elseif ($deviceName == 'Wohnzimmer') {
                            $deviceId = '0x0C';
                            $i2cchannel = 0;
                        }
                    }

                    if ($deviceId && $i2cchannel !== null) {
                        $devicesToControl[] = [
                            'name' => $deviceName,
                            'address' => $deviceId,
                            'i2cchannel' => $i2cchannel,
                        ];
                    }
                }

                if (!$devicesToControl || !$richtung) {
                    $log->error('Fehlende Parameter für Rolladenbefehl', [
                        'device' => $deviceName,
                        'richtung' => $richtung,
                    ]);
                }

                $commandsToControl = $richtung ? $devicesToControl : [];
                foreach ($commandsToControl as $device) {
                    $command_with_parameter = $path_to_rolladiono . " " . escapeshellarg((string)$device['i2cchannel']) . " " . escapeshellarg($device['address']) . " " . escapeshellarg($richtung);
                    $output = [];
                    $started_at = microtime(true);
                    $log->info('Starte Rolladenbefehl', [
                        'device' => $device['name'],
                        'i2cchannel' => $device['i2cchannel'],
                        'address' => $device['address'],
                        'direction' => $richtung,
                        'command' => $command_with_parameter,
                        'working_directory' => '/home/pi/RolloPi',
                        'php_uid' => function_exists('posix_geteuid') ? posix_geteuid() : null,
                        'php_version' => PHP_VERSION,
                    ]);
                    # capture stderr as well so we see errors from the script
                    exec($command_with_parameter . ' 2>&1', $output, $retval);
                    $execution_details = [
                        'device' => $device['name'],
                        'i2cchannel' => $device['i2cchannel'],
                        'address' => $device['address'],
                        'direction' => $richtung,
                        'command' => $command_with_parameter,
                        'output' => $output,
                        'output_line_count' => count($output),
                        'output_empty' => count($output) === 0,
                        'return_value' => $retval,
                        'duration_ms' => round((microtime(true) - $started_at) * 1000, 2),
                    ];
                    if ($retval === 0) {
                        $log->info('Rolladenbefehl ausgeführt', $execution_details);
                    } else {
                        $log->error('Rolladenbefehl fehlgeschlagen', $execution_details);
                    }
                }

                # zurück zur Rolladenseite...
                header('Location: index.php?page=rollaeden');
            }

            # Inhalt von Rolläden
            else if ($_GET['page'] == 'rollaeden') {
                echo '<p>Eine Liste mit Rolläden</p>';

                echo "
                    <div class='card'>
                        <b>Alle Rolläden</b><br>
                        <a class='ersterbtn' href='?page=fahreshutter&richtung=hoch&device=all'>Hoch</a>
                        <a class='ersterbtn' href='?page=fahreshutter&richtung=stop&device=all'>Stop</a>
                        <a class='ersterbtn' href='?page=fahreshutter&richtung=runter&device=all'>Runter</a>
                    </div>
                ";

                foreach ($rollaeden as $index => $row) {
                    $name = $row['name'];
                    $phone = $row['pos'];
                    $deviceUrlName = urlencode($name);

                    echo "
                    <div class='card'>
                        <img class='profile-picture' src='img/profile-picture.png'>
                        <b>$name</b><br>
                        $phone

                        <a class='ersterbtn' href='?page=fahreshutter&richtung=hoch&device=$deviceUrlName'>Hoch</a>
                        <a class='ersterbtn' href='?page=fahreshutter&richtung=stop&device=$deviceUrlName'>Stop</a>
                        <a class='ersterbtn' href='?page=fahreshutter&richtung=runter&device=$deviceUrlName'>Runter</a>
                    </div>
                    ";
                }
            } else if ($_GET['page'] == 'contacts') {
                echo "
                    <p>Diese Seite Kann gelöscht werden. Die ist nur noch zum Abschreiben da... <b>Kontakte</b></p>
                ";

                foreach ($rules as $index => $row) {
                    $name = $row['name'];
                    $phone = $row['phone'];

                    echo "
                    <div class='card'>
                        <img class='profile-picture' src='img/profile-picture.png'>
                        <b>$name</b><br>
                        $phone

                        <a class='phonebtn' href='tel:$phone'>Anrufen</a>
                        <a class='deletebtn' href='?page=delete&delete=$index'>Löschen</a>
                    </div>
                    ";
                }

                # Brauche ich wirklich ein Impressum?? 
            } else if ($_GET['page'] == 'legal') {
                echo "
                    Hier kommt das Impressum hin
                ";

                # Hier die Regeln! 
            } else if ($_GET['page'] == 'editRules') {
                $MorgensEarly = $rules['morgens']['early'];
                $MorgensLate = $rules['morgens']['late'];
                $AbendsEarly = $rules['abends']['early'];
                $AbendsLate = $rules['abends']['late'];
                $SonneEin = $rules['sonne']['ein'];
                $SonneRunter = $rules['sonne']['runter'];
                $SonneHoch = $rules['sonne']['hoch'];
                $Luftreduziert = $rules['luftreduziert'];
                $WinkelMorgens = $rules['morgens']['sonnenwinkel'] ?? -6;
                $WinkelStrasse = $rules['abends']['sonnenwinkel_strasse'] ?? -6;
                $WinkelGarten = $rules['abends']['sonnenwinkel_garten'] ?? -0.833;

                echo "$eineVariable";
                echo "$eineAndereVar";
                echo "
                    <div>
                        Auf dieser Seite kannst du die Regeln verwalten
                    </div>

                    <form action='?page=editRules' method='POST'>
                        <label>Zeit Morgens früherstens</label>
                        <input placeholder='00:00:00' name='morningearly' value='" . htmlspecialchars($MorgensEarly) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>
                    
                    <form action='?page=editRules' method='POST'>
                        <label>Zeit Morgens spätestens</label>
                        <input placeholder='00:00:00' name='morninglate' value='" . htmlspecialchars($MorgensLate) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>
                    
                    <form action='?page=editRules' method='POST'>
                        <label>Zeit Abends frühestens</label>
                        <input placeholder='00:00:00' name='eveningearly' value='" . htmlspecialchars($AbendsEarly) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>
                    
                    <form action='?page=editRules' method='POST'>
                        <label>Zeit Abends spätestens</label>
                        <input placeholder='00:00:00' name='eveninglate' value='" . htmlspecialchars($AbendsLate) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>
                    
                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenautomatik</label>
                        <input placeholder='true / false' name='Sonne' value='" . htmlspecialchars($SonneEin) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>

                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenautomatik Runter</label>
                        <input placeholder='00:00:00' name='SonneRunter' value='" . htmlspecialchars($SonneRunter) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>

                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenautomatik Hoch</label>
                        <input placeholder='00:00:00' name='SonneHoch' value='" . htmlspecialchars($SonneHoch) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>

                    <form action='?page=editRules' method='POST'>
                        <label>Lüfter reduzieren</label>
                        <input placeholder='true / false' name='LuftReduzieren' value='" . htmlspecialchars($Luftreduziert) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>
                    <hr style='margin: 20px 0;'>
                    <h3>Sonnenstand-Winkel</h3>
                    <div class='card' style='background-color: #f5f5dc; padding: 12px; margin-bottom: 15px;'>
                        <b>&#9432; Vordefinierte Sonnenwinkel (Referenz):</b><br>
                        <table style='margin-top: 8px; border-collapse: collapse;'>
                            <tr><td style='padding: 2px 12px 2px 0;'><b>-0.833&deg;</b></td><td>Sonnenauf-/untergang (Oberkante Sonne am Horizont)</td></tr>
                            <tr><td style='padding: 2px 12px 2px 0;'><b>-6&deg;</b></td><td>B&uuml;rgerliche D&auml;mmerung &ndash; man kann noch ohne Licht lesen</td></tr>
                            <tr><td style='padding: 2px 12px 2px 0;'><b>-12&deg;</b></td><td>Nautische D&auml;mmerung &ndash; Horizont noch sichtbar</td></tr>
                            <tr><td style='padding: 2px 12px 2px 0;'><b>-18&deg;</b></td><td>Astronomische D&auml;mmerung &ndash; vollst&auml;ndige Dunkelheit</td></tr>
                        </table>
                        <br>
                        <small>Negative Werte = Sonne unter dem Horizont. Je kleiner (negativer) der Wert, desto dunkler ist es.<br>
                        Beispiel: Bei <b>-6&deg;</b> ist es schon recht dunkel, bei <b>-0.833&deg;</b> geht die Sonne gerade unter.</small>
                    </div>

                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenwinkel Morgens (Rolladen hoch)</label>
                        <input type='number' step='0.1' min='-18' max='10' name='sonnenwinkelMorgens' value='" . htmlspecialchars($WinkelMorgens) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>

                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenwinkel Abends Stra&szlig;e (Rolladen runter)</label>
                        <input type='number' step='0.1' min='-18' max='10' name='sonnenwinkelStrasse' value='" . htmlspecialchars($WinkelStrasse) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>

                    <form action='?page=editRules' method='POST'>
                        <label>Sonnenwinkel Abends Garten (Rolladen runter)</label>
                        <input type='number' step='0.1' min='-18' max='10' name='sonnenwinkelGarten' value='" . htmlspecialchars($WinkelGarten) . "'>
                        <button type='Submit'>Absenden</button>
                    </form>                    
                ";
            } 
            # Startseite
            else { 
                echo '<p>Startseite der Haussteuerunng</p>';
                echo 'Sonnenaufgang: ' . htmlspecialchars($suntimes['sunrise'] ?? 'n/a') . '<br>';
                echo 'Sonnenuntergang: ' . htmlspecialchars($suntimes['sunset'] ?? 'n/a') . '<br>';
                echo '<br>';
                $t1 = $tempvals['sensor1']['temperature'] ?? $tempvals['sensor1']['temp'] ?? null;
                $t2 = $tempvals['sensor2']['temperature'] ?? $tempvals['sensor2']['temp'] ?? null;
                $weatherImg = '';
                if (array_key_exists('sonnenschein', $tempvals)) {
                    if ($tempvals['sonnenschein']) {
                        $weatherImg = '<img src="img/sun.svg" alt="Sonnenschein" class="icon-weather" title="Sonnenschein">';
                    } else {
                        $weatherImg = '<img src="img/cloud.svg" alt="Bewölkt" class="icon-weather" title="Bewölkt">';
                    }
                }
                echo 'Temperatur Kanal 1: ' . (isset($t1) ? htmlspecialchars(number_format($t1, 2)) . ' °C' : 'n/a') . ' ' . $weatherImg . '<br>';
                echo 'Temperatur Kanal 2: ' . (isset($t2) ? htmlspecialchars(number_format($t2, 2)) . ' °C' : 'n/a') . ' ' . $weatherImg . '<br>';
            }
            ?>
        </div>
    </div>

    <div class="footer">
        (C) 2022 Harald Fries
    </div>
</body>

</html>
