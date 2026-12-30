#!/bin/bash
set -e

# This script sets up the development environment

if [ "$EUID" -ne 0 ]; then
    if ! command -v sudo >/dev/null 2>&1; then
        echo "Bitte mit sudo ausführen (sudo wurde nicht gefunden)."
        exit 1
    fi
    exec sudo -- "$0" "$@"
fi

# ist RolloPi vorhanden?
if [ "$PWD" = "/home/pi/RolloPi" ]; then
    echo "Du befindest dich im richtigen Verzeichnis!"
else
    echo "Du bist NICHT im /home/pi/RolloPi Verzeichnis."
    echo "clone dieses Reop nach /home/pi/RolloPi und starte das script erneut"
    exit 1
fi

echo "Setting up the development environment..."
echo "Bitte aktivirer I2C und 1-wire mit dem tool 'raspi-config'"
echo "sudo raspi-config"
#bash ./scripts/enable-i2c.sh
#bash ./scripts/enable-1wire.sh

# Default: execute apt commands. Use -n/--no-apt to skip all apt calls.
DO_APT=1

usage() {
    echo "Usage: $0 [-n] [--no-apt] [-h] [--help]"
    echo "  -n, --no-apt   skip all apt update/install calls"
    echo "  -h, --help     show this help message"
}

# Parse short options with getopts; accept -n and -h
while getopts ":nh" opt; do
    case "$opt" in
        n)
            DO_APT=0
            ;;
        h)
            usage
            exit 0
            ;;
        \?)
            echo "Invalid option: -$OPTARG"
            usage
            exit 1
            ;;
    esac
done
shift $((OPTIND -1))

# Support long options (--no-apt, --help) if provided
for arg in "$@"; do
    case "$arg" in
        --no-apt)
            DO_APT=0
            ;;
        --help)
            usage
            exit 0
            ;;
        *)
            echo "Unknown option: $arg"
            usage
            exit 1
            ;;
    esac
done

# installiere benötigte pakete
echo "update apt und installiere pakete"
if [ "$DO_APT" -eq 1 ]; then
    sudo apt update
    sudo apt install -y git vim python3 
    sudo apt install -y python3-smbus python3-dev python3-venv python3-lgpio i2c-tools acl
    sudo apt remove -y python3-rpi.gpio
    sudo apt install -y php
    sudo apt install -y composer
else
    echo "--no-apt gesetzt: apt update/install wird übersprungen"
fi

# installiere benötigte logging fuer php module
sudo -u pi composer require --working-dir=/home/pi/RolloPi/webseite monolog/monolog

# Installiere Python-Abhängigkeiten in einer venv. Systempakete wie smbus
# bleiben über --system-site-packages für die venv verfügbar.
if [ ! -x /home/pi/RolloPi/.venv/bin/python ]; then
    sudo -u pi /usr/bin/python3 -m venv --system-site-packages /home/pi/RolloPi/.venv
fi
sudo -u pi /home/pi/RolloPi/.venv/bin/python -m pip install python-dateutil suncalc rpi-lgpio

# konfiguriere user www-data für den webserver zugriff auf I2C
echo "bearbeite user www-data"
echo "Füge www-data zur i2c-Gruppe hinzu und erstelle udev-Regel für i2c-Geräte"
if ! getent group i2c >/dev/null 2>&1; then
    echo "Gruppe 'i2c' existiert nicht, erstelle sie"
    groupadd i2c
fi
usermod -a -G i2c www-data
setfacl -m u:www-data:--x /home/pi

# Erstelle udev-Regel, die i2c-Geräte für Gruppe i2c lesbar/ Schreibbar macht
#UDEV_RULE="/etc/udev/rules.d/99-i2c.rules"
#echo "KERNEL==\"i2c-[0-9]*\", MODE=\"0660\", GROUP=\"i2c\"" | sudo tee "$UDEV_RULE" >/dev/null
#sudo udevadm control --reload-rules && sudo udevadm trigger
#echo "udev-Regel $UDEV_RULE gesetzt und Regeln neu geladen"

# kopiere webseite
echo "kopiere webseite"
# Entferne die Standard-Apache-Startseite, damit index.php des Projekts beim Aufruf der Pi-IP genutzt wird.
if [ -f /var/www/html/index.html ]; then
    sudo rm -f /var/www/html/index.html
fi
sudo cp ./webseite/index.php /var/www/html/
sudo cp ./webseite/style.css /var/www/html/
sudo mkdir -p /var/www/html/img/
sudo cp ./webseite/img/* /var/www/html/img/
sudo cp ./webseite/hardware_config_Brentanoweg.json /var/www/html/hardware_config_Brentanoweg.json
sudo cp ./webseite/hardware_config_AmLohrein.json /var/www/html/hardware_config_AmLohrein.json
sudo cp -r ./webseite/vendor/ /var/www/html/vendor/

# RAM-Disk für Webseite und Sensor-Dienste
mkdir -p /home/pi/RolloPi/ramdisk
WWW_DATA_GID=$(getent group www-data | cut -d: -f3)
if [ -z "$WWW_DATA_GID" ]; then
    echo "Gruppe www-data wurde nicht gefunden."
    exit 1
fi
FSTAB_LINE="tmpfs /home/pi/RolloPi/ramdisk tmpfs size=100M,uid=pi,gid=$WWW_DATA_GID,mode=2775 0 0"

# Vorhandene Einträge für diesen Mountpoint ersetzen, damit keine doppelten
# fstab-Einträge entstehen und die Rechte auch bei erneuter Ausführung stimmen.
if ! (
    set -o pipefail
    awk -v mountpoint="/home/pi/RolloPi/ramdisk" -v replacement="$FSTAB_LINE" '
        $2 == mountpoint {
            if (!updated) {
                print replacement
                updated = 1
            }
            next
        }
        { print }
        END {
            if (!updated) {
                print replacement
            }
        }
    ' /etc/fstab | sudo tee /etc/fstab.tmp >/dev/null
); then
    echo "Fehler beim Aktualisieren von /etc/fstab."
    exit 1
fi
if ! sudo chmod --reference=/etc/fstab /etc/fstab.tmp ||
   ! sudo chown --reference=/etc/fstab /etc/fstab.tmp ||
   ! sudo mv /etc/fstab.tmp /etc/fstab; then
    echo "Fehler beim Installieren des RAM-Disk-Eintrags in /etc/fstab."
    sudo rm -f /etc/fstab.tmp
    exit 1
fi

# systemd muss die aktualisierte fstab vor dem Mounten neu einlesen.
sudo systemctl daemon-reload

# RAM-Disk einhängen, damit Initialdateien nicht im darunterliegenden
# Verzeichnis statt im flüchtigen Dateisystem angelegt werden.
if ! mountpoint -q /home/pi/RolloPi/ramdisk; then
    if ! sudo mount /home/pi/RolloPi/ramdisk; then
        echo "Fehler beim Einhängen der RAM-Disk."
        exit 1
    fi
fi

# Rechte auch für die aktuell eingehängte RAM-Disk sofort setzen.
if ! sudo chown pi:www-data /home/pi/RolloPi/ramdisk ||
   ! sudo chmod 2775 /home/pi/RolloPi/ramdisk; then
    echo "Fehler beim Setzen der RAM-Disk-Berechtigungen."
    exit 1
fi

# Regeln mit den eingecheckten Defaults initialisieren, aber keine bereits
# vorhandenen Einstellungen überschreiben.
if [ ! -e /home/pi/RolloPi/ramdisk/regeln.json ]; then
    if ! sudo install -o pi -g www-data -m 0664 ./regeln.json /home/pi/RolloPi/ramdisk/regeln.json; then
        echo "Fehler beim Initialisieren von ramdisk/regeln.json."
        exit 1
    fi
fi

# konfiguriere systemd für autostart
echo "configuriere systemd"
sudo cp ./systemd/rolladenAutomatik.service /etc/systemd/system/
sudo cp ./systemd/luefterAutomatik.service /etc/systemd/system/
sudo cp ./systemd/fritzboxCallMonitor.service /etc/systemd/system/
sudo cp ./systemd/klingelUeberwachung.service /etc/systemd/system/
sudo cp ./systemd/tempSensoren.service /etc/systemd/system/
sudo cp ./systemd/lichtSensor.service /etc/systemd/system/
sudo chmod 644 /etc/systemd/system/rolladenAutomatik.service
sudo chmod 644 /etc/systemd/system/luefterAutomatik.service
sudo chmod 644 /etc/systemd/system/fritzboxCallMonitor.service
sudo chmod 644 /etc/systemd/system/klingelUeberwachung.service
sudo chmod 644 /etc/systemd/system/tempSensoren.service
sudo chmod 644 /etc/systemd/system/lichtSensor.service
sudo systemctl daemon-reload
sudo systemctl restart apache2
sudo systemctl enable rolladenAutomatik.service
sudo systemctl enable luefterAutomatik.service
sudo systemctl enable fritzboxCallMonitor.service
sudo systemctl enable klingelUeberwachung.service
sudo systemctl enable tempSensoren.service
sudo systemctl enable lichtSensor.service
sudo systemctl start rolladenAutomatik.service
sudo systemctl start luefterAutomatik.service
sudo systemctl start fritzboxCallMonitor.service
sudo systemctl start klingelUeberwachung.service
sudo systemctl start tempSensoren.service
sudo systemctl start lichtSensor.service
