#!/usr/bin/env python3
"""Scan I2C addresses on bus 1 and on every TCA9548A channel."""

import sys
from pathlib import Path


I2C_BUS = 1
MIN_ADDRESS = 0x03
MAX_ADDRESS = 0x77
TCA9548A_ADDRESSES = range(0x70, 0x78)
CHANNELS = range(8)


def scan_addresses(bus, addresses=range(MIN_ADDRESS, MAX_ADDRESS + 1)):
    """Return addresses that acknowledge an SMBus read-byte probe."""
    found = []
    for address in addresses:
        try:
            bus.read_byte(address)
        except OSError:
            continue
        found.append(address)
    return found


def find_multiplexer_address(bus):
    candidates = scan_addresses(bus, TCA9548A_ADDRESSES)
    if not candidates:
        raise RuntimeError("Kein Gerät im TCA9548A-Adressbereich 0x70–0x77 gefunden.")
    if len(candidates) > 1:
        addresses = ", ".join(f"0x{address:02X}" for address in candidates)
        raise RuntimeError(
            f"Mehrere Geräte im TCA9548A-Adressbereich gefunden ({addresses}); "
            "Multiplexer-Adresse ist nicht eindeutig."
        )
    return candidates[0]


def scan_devices(bus, multiplexer_address, select_channel):
    """Scan the main bus and all channels, then leave the multiplexer disabled."""
    bus.write_byte(multiplexer_address, 0)
    try:
        devices = [("Hauptbus", address) for address in scan_addresses(bus)]
        for channel in CHANNELS:
            select_channel(multiplexer_address, channel)
            addresses = scan_addresses(bus)
            devices.extend(
                (f"Kanal {channel}", address)
                for address in addresses
                if address != multiplexer_address
            )
        return devices
    finally:
        bus.write_byte(multiplexer_address, 0)


def format_table(devices):
    rows = [("Kanal", "I2C-Adresse")]
    rows.extend((channel, f"0x{address:02X}") for channel, address in devices)
    channel_width = max(len(row[0]) for row in rows)
    address_width = max(len(row[1]) for row in rows)
    separator = f"+-{'-' * channel_width}-+-{'-' * address_width}-+"
    lines = [separator]
    lines.extend(
        f"| {channel:<{channel_width}} | {address:<{address_width}} |"
        for channel, address in rows
    )
    lines.append(separator)
    return "\n".join(lines)


def main():
    if __package__ in (None, ""):
        sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

    try:
        import smbus
        from drivers import TCA9548A
    except ImportError as error:
        print(f"Fehler beim Laden der I2C-Abhängigkeit: {error}", file=sys.stderr)
        return 1

    try:
        bus = smbus.SMBus(I2C_BUS)
    except OSError as error:
        print(f"I2C-Bus {I2C_BUS} kann nicht geöffnet werden: {error}", file=sys.stderr)
        return 1

    try:
        multiplexer_address = find_multiplexer_address(bus)
        print(f"TCA9548A-Kandidat gefunden bei 0x{multiplexer_address:02X}.")
        devices = scan_devices(bus, multiplexer_address, TCA9548A.I2C_setup)
    except (OSError, RuntimeError) as error:
        print(f"I2C-Scan fehlgeschlagen: {error}", file=sys.stderr)
        return 1
    finally:
        bus.close()

    print(format_table(devices))
    return 0


if __name__ == "__main__":
    sys.exit(main())
