import unittest

from scripts.i2c_scan import find_multiplexer_address, scan_addresses, scan_devices


class FakeBus:
    def __init__(self):
        self.selected_channel = None
        self.root_addresses = {0x70, 0x21}
        self.channel_addresses = {0: {0x30}, 7: {0x48}}

    def read_byte(self, address):
        visible = self.root_addresses.copy()
        if self.selected_channel is not None:
            visible.update(self.channel_addresses.get(self.selected_channel, set()))
        if address not in visible:
            raise OSError("no device")
        return 0

    def write_byte(self, address, value):
        if address != 0x70:
            raise OSError("no multiplexer")
        self.selected_channel = value.bit_length() - 1 if value else None


class I2CScanTests(unittest.TestCase):
    def setUp(self):
        self.bus = FakeBus()

    def test_scan_addresses_only_returns_acknowledging_addresses(self):
        self.assertEqual(scan_addresses(self.bus, [0x21, 0x22]), [0x21])

    def test_finds_single_tca9548a_candidate(self):
        self.assertEqual(find_multiplexer_address(self.bus), 0x70)

    def test_scans_root_and_channels_and_disables_mux_afterward(self):
        def select_channel(address, channel):
            self.bus.write_byte(address, 1 << channel)

        devices = scan_devices(self.bus, 0x70, select_channel)

        self.assertIn(("Hauptbus", 0x70), devices)
        self.assertIn(("Hauptbus", 0x21), devices)
        self.assertIn(("Kanal 0", 0x30), devices)
        self.assertIn(("Kanal 7", 0x48), devices)
        self.assertNotIn(("Kanal 0", 0x70), devices)
        self.assertIsNone(self.bus.selected_channel)


if __name__ == "__main__":
    unittest.main()
