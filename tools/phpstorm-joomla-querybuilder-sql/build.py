"""Builds dist/joomla-querybuilder-sql-<version>.jar against an installed PhpStorm, without Gradle.

Usage: python build.py [path to PhpStorm]   (or set PHPSTORM_HOME)
"""

import glob
import os
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = os.path.dirname(os.path.abspath(__file__))
DEFAULT_IDE = r"C:\Program Files\JetBrains\PhpStorm 2026.3.1"


def main():
    ide = sys.argv[1] if len(sys.argv) > 1 else os.environ.get("PHPSTORM_HOME", DEFAULT_IDE)
    javac = os.path.join(ide, "jbr", "bin", "javac.exe" if os.name == "nt" else "javac")

    if not os.path.isfile(javac):
        sys.exit(f"No javac in {ide}/jbr: pass the PhpStorm folder as the first argument.")

    jars = []
    for folder in ("lib", os.path.join("plugins", "php-impl", "lib")):
        jars += glob.glob(os.path.join(ide, folder, "**", "*.jar"), recursive=True)

    sources = glob.glob(os.path.join(ROOT, "src", "main", "java", "**", "*.java"), recursive=True)
    plugin_xml = os.path.join(ROOT, "src", "main", "resources", "META-INF", "plugin.xml")
    version = re.search(r"<version>([^<]+)</version>", open(plugin_xml, encoding="utf-8").read()).group(1)

    classes = tempfile.mkdtemp(prefix="joomlasql-")
    try:
        argfile = os.path.join(classes, "javac.args")
        with open(argfile, "w", encoding="utf-8") as args:
            args.write("-cp\n\"" + os.pathsep.join(jars).replace("\\", "/") + "\"\n")
            for source in sources:
                args.write("\"" + source.replace("\\", "/") + "\"\n")

        out = os.path.join(classes, "out")
        subprocess.run([javac, "--release", "21", "-encoding", "UTF-8", "-Xlint:deprecation",
                        "-d", out, "@" + argfile], check=True)

        os.makedirs(os.path.join(ROOT, "dist"), exist_ok=True)
        target = os.path.join(ROOT, "dist", f"joomla-querybuilder-sql-{version}.jar")
        with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as jar:
            jar.writestr("META-INF/MANIFEST.MF", "Manifest-Version: 1.0\r\n\r\n")
            jar.write(plugin_xml, "META-INF/plugin.xml")
            for path in glob.glob(os.path.join(out, "**", "*.class"), recursive=True):
                jar.write(path, os.path.relpath(path, out).replace("\\", "/"))

        print(target)
    finally:
        shutil.rmtree(classes, ignore_errors=True)


if __name__ == "__main__":
    main()
