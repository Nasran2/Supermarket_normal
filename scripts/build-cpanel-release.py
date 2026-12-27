#!/usr/bin/env python3
"""Build a fresh cPanel upload without local credentials, data or dev dependencies."""

import json
from pathlib import Path
import shutil
import stat
import subprocess
import tempfile
import zipfile


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "output/releases/twin-pos-cpanel-new-install.zip"
IGNORED = {".DS_Store", "__pycache__", ".git", "node_modules"}


def copy_tree(source, target):
    for path in sorted(source.rglob("*")):
        relative = path.relative_to(source)
        if any(part in IGNORED for part in relative.parts):
            continue
        if path.is_symlink():
            raise RuntimeError(f"Unexpected symlink in release input: {relative}")
        if path.is_file():
            destination = target / relative
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(path, destination)


def main():
    subprocess.run(["npm", "run", "build"], cwd=ROOT, check=True)
    with tempfile.TemporaryDirectory(prefix="twin-pos-release-") as temporary:
        stage = Path(temporary)
        for name in ("app", "config", "resources", "routes"):
            copy_tree(ROOT / name, stage / name)
        for name in ("data", "factories", "migrations", "seeders"):
            copy_tree(ROOT / "database" / name, stage / "database" / name)
        for name in ("app.php", "providers.php"):
            (stage / "bootstrap").mkdir(exist_ok=True)
            shutil.copyfile(ROOT / "bootstrap" / name, stage / "bootstrap" / name)
        for name in ("build", "fonts", "help-assets"):
            copy_tree(ROOT / "public" / name, stage / "public" / name)
        for name in ("index.php", ".htaccess", "favicon.ico", "robots.txt"):
            shutil.copyfile(ROOT / "public" / name, stage / "public" / name)
        for name in ("artisan", "composer.json", "composer.lock", ".env.example"):
            shutil.copyfile(ROOT / name, stage / name)

        directories = (
            "bootstrap/cache", "storage/app/private", "storage/app/public",
            "storage/framework/cache/data", "storage/framework/sessions",
            "storage/framework/views", "storage/logs",
        )
        for name in directories:
            directory = stage / name
            directory.mkdir(parents=True, exist_ok=True)
            (directory / ".gitignore").write_text("*\n!.gitignore\n", encoding="utf-8")
        shutil.copyfile(ROOT / "storage/app/public/.htaccess", stage / "storage/app/public/.htaccess")
        # Use hosting rewrites, without an installation-specific cPanel PHP handler.
        rewrite = (ROOT / "docs/deployment/cpanel-root.htaccess").read_text()
        rewrite = rewrite.split("# Handler copied", 1)[0]
        (stage / ".htaccess").write_text(rewrite, encoding="utf-8")
        (stage / "docs/deployment").mkdir(parents=True)
        shutil.copyfile(ROOT / "docs/deployment/CPANEL-NEW-INSTALL.md", stage / "docs/deployment/CPANEL-NEW-INSTALL.md")

        subprocess.run([
            "composer", "install", "--no-dev", "--prefer-dist", "--optimize-autoloader",
            "--no-scripts", "--no-interaction", "--no-progress",
        ], cwd=stage, check=True)
        subprocess.run(["composer", "check-platform-reqs", "--no-dev"], cwd=stage, check=True)

        manifest = json.loads((stage / "public/build/manifest.json").read_text())
        for entry in manifest.values():
            for asset in [entry["file"], *entry.get("css", []), *entry.get("assets", [])]:
                if not (stage / "public/build" / asset).is_file():
                    raise RuntimeError(f"Missing build asset: {asset}")
        installed = json.loads((stage / "vendor/composer/installed.json").read_text())
        if installed.get("dev") or installed.get("dev-package-names"):
            raise RuntimeError("Release unexpectedly includes development dependencies")

        OUTPUT.parent.mkdir(parents=True, exist_ok=True)
        pending = OUTPUT.with_suffix(".zip.tmp")
        with zipfile.ZipFile(pending, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=6) as archive:
            for path in sorted(stage.rglob("*")):
                if path.is_symlink():
                    raise RuntimeError("Release must not contain machine-specific symlinks")
                if path.is_file():
                    relative = path.relative_to(stage)
                    if any(part in IGNORED for part in relative.parts):
                        continue
                    if path.name == ".env" or path.suffix in {".sqlite", ".log"}:
                        raise RuntimeError(f"Local state found in release: {relative}")
                    info = zipfile.ZipInfo.from_file(path, str(relative))
                    info.external_attr = (stat.S_IFREG | 0o644) << 16
                    info.compress_type = zipfile.ZIP_DEFLATED
                    archive.writestr(info, path.read_bytes())
        with zipfile.ZipFile(pending) as archive:
            damaged = archive.testzip()
            if damaged:
                raise RuntimeError(f"Corrupt ZIP entry: {damaged}")
        pending.replace(OUTPUT)
        print(f"Fresh installation ZIP: {OUTPUT} ({OUTPUT.stat().st_size / 1024 / 1024:.1f} MB)")


if __name__ == "__main__":
    main()
