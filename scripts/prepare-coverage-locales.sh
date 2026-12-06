#!/usr/bin/env bash
set -euo pipefail

# Build job-local locale data without changing the shared runner's system locale.
locale_root=${1:?Usage: prepare-coverage-locales.sh OUTPUT_DIRECTORY}
mkdir -p "$locale_root"
locale_root=$(cd "$locale_root" && pwd)
sources=/usr/share/i18n
if [[ ! -f "$sources/locales/en_US" || ! -f "$sources/locales/de_DE" ]]; then
    mkdir -p "$locale_root/package"
    (cd "$locale_root/package" && apt-get download locales)
    packages=("$locale_root"/package/locales_*.deb)
    [[ ${#packages[@]} -eq 1 && -f "${packages[0]}" ]]
    dpkg-deb --extract "${packages[0]}" "$locale_root/package/root"
    sources="$locale_root/package/root/usr/share/i18n"
fi

export I18NPATH="$sources"
gzip -dc "$sources/charmaps/UTF-8.gz" > "$locale_root/UTF-8"
for locale in en_US de_DE; do
    localedef --no-archive -i "$sources/locales/$locale" -f "$locale_root/UTF-8" "$locale_root/$locale.UTF-8"
done
export LOCPATH="$locale_root"
php -r 'foreach (["en_US.UTF-8", "de_DE.UTF-8"] as $locale) { if (setlocale(LC_MONETARY, $locale) === false) { fwrite(STDERR, "Required monetary locale unavailable: ".$locale.PHP_EOL); exit(1); } }'
if [[ -n ${GITHUB_ENV:-} ]]; then printf 'LOCPATH=%s\n' "$LOCPATH" >> "$GITHUB_ENV"; fi
