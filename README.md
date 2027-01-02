Das ist ein Webserver, der auf einem RaspberryPi läuft und im Haus die Rolläden und Lüfter steuert 


#Autotart
Den Pfand in der Datei automatisierung.service anpassen.
Die Datei automatisierung.service nach /lib/systemd/system/ kopieren
Berechtigung setzen: sudo chmod 644 /lib/systemd/system/automatisierung.service

Configure systemd
sudo systemctl daemon-reload
sudo systemctl enable automatisierung.service

#Webseite
Die webseite ist mit PHP geschrieben.
Die Geräte werden hardcoded angelegt. Ist zwar nicht flexiebel aber einfach....
Die Seiten werden über die URL ausgewählt. 
Es gibt je eine Seite für die Lüfter und die Rolläden. Auf diesen können die Geräte manuel gesteuert werden.
Auf der Seite Regeln wird die aktuelle Konfiguration der automatik angezeigt und kann angepasst werden.
Es gibt noch weitere Seiten, die Aktionen ausführen (Rolläden fahren, Lüfter schalten) aber nichts anzeigen und automatisch auf die Rolladen- bzw Lüfter- Seite umleiten.
Die PHP, css Dateien und der img Ordner müsssen nach /var/www/html kopiert werden. (Wahlweise Link) 
#Automatik
automatik.py wird über systemd automatisch gestartet.
Es liest die regeln.json ein und läuft dann in einer endlosschleife. Alle 2 Sekunden wird überprüft, ob zu dieser Zeit eine aktion nötig ist.

In `rolladenAddr.json` kann pro Rollladen mit `"auto_down": false` das automatische Runterfahren deaktiviert werden. Das gilt für Abendautomatik und Sonnenschutz; das morgendliche Hochfahren bleibt aktiv. Nicht gesetzte Werte erlauben das Runterfahren weiterhin. Nach einer Änderung muss der Dienst neu gestartet werden.

Die Taster für die gemeinsame Steuerung sind aktiv-LOW an GPIO17 (hoch), GPIO18 (runter) und GPIO27 (stop) angeschlossen. Die Automatik konfiguriert diese Pins mit internem Pull-up; die Taster schalten den jeweiligen Pin gegen GND. Auf der Rolladen-Webseite steuert der Eintrag „Alle Rolläden“ alle Geräte der aktiven Hardware-Konfiguration gemeinsam.


#Rasbian OS

https://www.abelectronics.co.uk/kb/article/1/i2c--smbus-and-raspbian-linux

-activiere i2c:
sudo raspi-config

-activiere onewire:
sudo raspi-config

-install: 
sudo apt-get update
sudo apt install git vim 
sudo apt install python3 
sudo apt-get install python3-smbus python3-dev python3-lgpio i2c-tools

Für Raspberry Pi 5 verwendet das Setup `rpi-lgpio` als kompatiblen Ersatz für
`RPi.GPIO`; die GPIO-Aufrufe im Python-Code bleiben dadurch unverändert.

-test i2c:
sudo i2cdetect -y 1

Alle I2C-Adressen am Hauptbus und hinter einem TCA9548A lassen sich mit
`python3 scripts/i2c_scan.py` anzeigen. Das Programm sucht den Multiplexer im
üblichen Adressbereich `0x70`–`0x77`, scannt danach den Hauptbus und alle acht
Kanäle und schaltet den Multiplexer zum Schluss wieder ab. Geräte werden nur
mit Kanal und Adresse ausgegeben; eine Typ-Erkennung findet nicht statt. Ein
antwortendes Gerät im Adressbereich ist zunächst nur ein Multiplexer-Kandidat,
da sich der Bausteintyp nicht allein aus der I2C-Adresse ableiten lässt.

Der Scan fragt jede mögliche Adresse mit einem SMBus-Read-Byte ab. Wie bei
anderen I2C-Scannern können solche Abfragen bei einzelnen Geräten einen
Lesezugriff auslösen.

-python
wir brauchen python3 und python-is-python3
sudo apt-get install python3-pip

pip3 install suncalc
pip3 install python-dateutil

sudo apt install php

in /etc/passwd dem user www-data die /bin/bash als shell geben.

index.php, styles.css und img/ nach /var/www/html/ kopieren.


- logging:
Loginformationen finden sich im journald
journalctl -n 30 -u rolladenAutomatik.service 
journalctl -n 30 -u luefterAutomatik.service 
journalctl -n 30 -u fritzboxCallMonitor.service 
journalctl -n 30 -u klingelUeberwachung.service 
journalctl -n 30 -u tempSensoren.service 

journalctl -n 30 -t webseite

journal beenden mit "q" 

TODO:
# Alles was sich zwischen Golle und Crumscht unterscheidet in separate Dateien auslagern, um branches so nah wie möglich zusammen zu halten
    - Webseite in mehrere *.php files aufteilen und mit include('header.php'); einbinden
    - I2C Addressen in json auslagern - OK
    - Dateinamen eideutiger machen
    - Ordnerstruktur verbessern
    - Kommunikation auf WebSocket umstellen 
    - Für jeden Raum eine Seite anlegen, mit Hintergrundbild
    - API Dokumentieren
    
# Sonnensensor in betrieb nehmen
# Telefon Signal überwachen und Ton ausgeben
# Klingel Signal überwachen und Ton ausgeben - ok
