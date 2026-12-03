"""Check the release metadata that WordPress.org reads from the package."""

import re
import unittest
from pathlib import Path


PLUGIN = Path(__file__).resolve().parents[2] / "plugin/trunk"


class PackageMetadataTest(unittest.TestCase):
    def test_tested_up_to_is_declared_only_in_the_readme_header(self):
        readme_header = (PLUGIN / "readme.txt").read_text().split("\n\n", 1)[0]
        fields = re.findall(r"(?im)^Tested up to:[ \t]*(\S+)[ \t]*$", readme_header)
        self.assertEqual(len(fields), 1, "Expected one Tested up to value in the readme header")

        with (PLUGIN / "Install.php").open("rb") as main_file:
            plugin_header = main_file.read(8192)
        self.assertNotRegex(plugin_header, rb"(?im)^[ \t/*#@]*Tested up to:")
