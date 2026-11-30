# Nástroje TinyCat

## Zdroje referenčních modulů

`php tools/modules/module.php create Notes` vytvoří minimální neaktivní modul
v `modules/Notes/`: manifest formátu 2 a `src/Module.php` s veřejnou stránkou.
Existující adresář nepřepíše. ID `example.notes` nahraď vlastním stabilním ID.
`php tools/modules/module.php check Notes` nejprve připraví ignorované runtime
kopie stejným bezpečným postupem jako `prepare.php`, potom ověří metadata, providery, registry,
routy, admin callbacky a odkazy assetů nad zdroji včetně kanonických závislostí.
Neprovádí inicializaci, instalaci, migrace ani provozní callbacky. Kontrola načítá
PHP deklarace vybraného modulu; používej ji pouze pro důvěryhodné zdroje.

`php tools/modules/prepare.php` připraví ignorovanou vývojovou kopii z
`modules/<Name>/` do `App/Modules/<Name>/`. Zachová bajty souborů včetně
migračních checksumů, odmítá přepsat vlastní lokální úpravy a nespouští PHP
modulu. Kanonické zdroje patří do `modules/`; runtime i instalátor používají
nadále `App/Modules/`. Runnery testů a ne-core distribuční buildy používají
stejnou přípravu. Core build zůstává nezávislý na dostupnosti modulů.

`php tools/release/build-module.php --module=modules/Social --version=X.Y.Z`
sestaví samostatný ZIP. Výslovně zadaný lokální `App/Modules/Name` je také
podporovaný vstup. ZIP obsahuje instalační cesty a metadata pro existující
runtime, nikoli kořenovou vývojovou složku.

`php tools/modules/sign-catalog.php` podepíše přesné bajty `modules/catalog.json`
privátním Ed25519 klíčem z chráněného vývojového úložiště. Výstup
`modules/catalog.sig` je veřejný. Volby `--catalog`, `--key`, `--output` mění
vstupy/výstup; klíč lze předat také `TINYCAT_UPDATE_SIGNING_KEY`. Podpis má
vlastní kontext `tinycat.module-catalog.v1` + LF, aby se nesměšoval s podpisy
aktualizačních manifestů. Privátní klíče nepatří do katalogu ani Git historie.

`tools/release/release-update-rehearsal.php --artifact=PATH` ověřuje podepsaný
update a rollback proti publikovanému tagu `v<baseline-version>`. Pro ověření
řetězce přes dosud nevydaný přemosťovací kandidát lze navíc zadat
`--baseline-ref=<celý 40znakový commit SHA>` a odpovídající `--baseline-version`.
Jde o vstup do stejného izolovaného runneru, nikoli o vytvoření nebo publikaci tagu.
Takový výsledek vždy označ jako ověření kandidáta, ne publikované verze.

`--product=tinycat.core` ověří samostatný podepsaný core update a rollback.
Výchozí historická varianta je `tinycat.social`; `--direct-web --cached-autoload`
platí pro obě. Core baseline neobsahuje žádné zdroje funkčních modulů. Builder
`tools/release/build-update.php` nyní bez `--assembly` vytváří core; původní
produktový bridge vyžaduje explicitní `--assembly=platform`.

`--asset-worker-no-ctype` ponechá ctype v původním updateru, ale ověřeně je
vypne jeho novým PHP procesům. Reprodukuje rozdílné konfigurace webového a CLI
PHP při sestavení assetů během podepsané aktualizace.

Příkazy spouštěj z kořene repozitáře. Hlavní vstup pro vývoj a CI je
`composer preflight`; jeho [runner](preflight.php) skládá jednotlivé kontroly.
Produkční aplikace tyto nástroje nenačítá a distribuční balíčky je neobsahují.
Composer timeout je vypnutý pouze pro preflight, protože plná sada nativních
browser testů může přesáhnout jeho výchozích 300 sekund. Limity jednotlivých
testů a CI zůstávají platné.

## Běžné kontroly a assety

Pro izolovanou opravu lze spojit všechny levné zdrojové kontroly s vybranými
PHP skupinami v existujícím runneru:

```sh
composer preflight -- --tests=tests/domains/status/link-parser.php
```

ID vybírej podle dopadu z `php tests/run.php --list`; seznam lze oddělit čárkami.
Volba `--tests` se předává hlavnímu runneru jako jeho existující `--only`.
Výstup i report označují cílený rozsah; nejde o celý preflight. Prázdný nebo
neplatný výběr selže. Bez této volby zůstává rozsah preflightu úplný.
Ruční GitHub workflow **Quality gates** nabízí stejný vstup `test_groups`;
prázdný vstup a automatické push/PR/plánované běhy zachovávají celý preflight.
Volba `--jobs=1|2|3` nastavuje mez souběhu prověřených PHP skupin (výchozí 3).
Runner zároveň odečítá rodiče a rezervuje deklarované vnořené workery do
limitu čtyř procesů; neprověřené skupiny běží výhradně. Ruční CI nabízí vstup
`jobs`. Podrobnosti a přímá procesní regrese jsou v
[testovacím návodu](../tests/README.md).

| Účel | Vstup |
| --- | --- |
| PHP syntaxe | `php tools/quality/php-lint.php` |
| Styl | `composer style` |
| Security a závislosti | `composer security` |
| Překladové katalogy a klientské deklarace | `php tools/quality/check-translations.php` |
| UI/modal/popover kontrakty | `php tests/quality/ui-contracts.php` |
| Dosažitelnost a velikosti assetů | `php tools/assets/asset-report.php --check` |
| Generovaný UI inventář | `python tools/assets/ui-inventory.py` |
| Generované schéma komponent pro editor | `php tools/quality/component-schema.php` |
| Jednotný zápis komponentových katalogů | `php tools/quality/component-format.php --check` nebo `--write` |

`tools/assets/compile-assets.php`, `tools/quality/modal-contracts.php`, `tools/quality/ui-contracts.php`,
`tools/quality/translation-catalogs.php` a `tools/quality/client-translations.php` poskytují načítané build
funkce; nejde ve všech případech o samostatné CLI příkazy. Používej jejich
runner nebo release builder.

`php tools/assets/compile-assets.php --publish` sestaví inventář zdrojového
testovacího runtime bez připojení k databázi či deployment lifecycle. Kanonický
testovací runner jej připraví jednou před vybranými skupinami. Pro živou
instalaci používej `php App/Console.php assets` se zámkem a zálohou.

`component-syntax.php` vlastní autorskou gramatiku komponent používanou build
validátorem i generátorem JSON schématu. Diagnostika obsahuje zdroj, název
komponenty a cestu k chybnému poli. [Reference zápisu](../docs/reference/component-catalog.md)
popisuje rozdělení odpovědností i připojení schématu do editoru.

`asset-report.php --check --assembly=platform` ověřuje kombinovaný výběr
produkčních modulů proti stejným rozpočtům. Tuto nadmnožinu kontroluje také
`tests/assets/budgets.php`; nepřidává druhý úplný build do testovací skupiny.

## Release, data a měření

Lokální Memcached na Windows spravuje [tools/support/memcached.ps1](support/memcached.ps1):

```powershell
& tools/support/memcached.ps1 start -Executable E:/laragon/bin/memcached/memcached-1.6.8-win64-mingw/memcached.exe
& tools/support/memcached.ps1 status
& tools/support/memcached.ps1 stop
```

Cestu k nainstalované binárce určuje `-Executable`, případně PATH. Nástroj nic
nestahuje, nemění služby ani PHP konfiguraci. Poslouchá pouze na `127.0.0.1`,
vypíná UDP; volitelné `-Port` a `-MemoryMB` mají výchozí hodnoty 11211 a 64.
PID, čas spuštění a logy ukládá přes workspace helper do `.work/tools/memcached/`.
Zastaví pouze proces se shodnou uloženou identitou; cizí server nepřebírá ani
neprovádí `flush_all`. Server po skončení příkazu zůstává spuštěný.
PHP klient vyžaduje rozšíření **memcached**, nikoli **memcache**. Pro jednorázové
ověření lze použít `php -d extension=memcached --ri memcached`; při testech
s potomky musí rozšíření načíst také jejich PHP konfigurace. Testovací runner
používá vlastní klíče, živou konfiguraci kvůli testům nepřepínej.

Živá instalace `tinycat.test` má root `E:/laragon/www/tinycat`, nikoli tento
checkout. Provozní CLI patří do externí instalace; u vývojových nástrojů
ověř podporovaný cílový parametr a skutečný root před datovou operací.
Lokální konfigurace checkoutu je jen CLI/test odkaz. [Cesty a synchronizace](../docs/development/local-environment.md).

Lokální release kopie drž jen pro poslední tři publikované verze; shodné
stažené balíčky a pracovní buildy nehromaď. Tato retence nemaže Git historii,
publikované migrace, klíče, média ani rollback zálohy. Auditní buildy nejsou
oficiální release. Provedený [úklid a měření](../docs/audits/test-optimization-and-local-cleanup-2026-11-12.md)
uvádí zachované cesty a výjimky; builder nic nemaže automaticky.

- [Aktualizace a podpisy](../docs/operations/updates.md): `tools/release/build-update.php`,
  `tools/release/update-key.php`, `tools/release/verify-update.php`. Ruční kontrolu existujícího balíčku
  zajišťuje `tools/release/artifact-preflight.php`; produktový MySQL update scénář má
  `tools/release/release-update-rehearsal.php`: předaný artefakt zkouší na samostatné
  MySQL database against completed published 9.0.5, including data and standard rollback.
  The existing `tests/release/update-rehearsal.php` exercises this supported baseline.
  Nejde o běžné bezparametrové kontroly.
- [Import a porovnání verzí](../docs/performance/benchmark.md):
  `tools/data/demo-import.php`, `tools/performance/compare-performance.php`, `tools/performance/scale-benchmark.php`.
- [HTTP a SQL profilování](../docs/performance/profiling.md):
  `tools/performance/prepare-performance.php`, `tools/performance/profile-performance.php`, `tools/performance/instrument-performance.php`.
- [Text příspěvků](../docs/contracts/post-text-contract.md): `tools/maintenance/post-text-cleanup.php`.
- [Odkazy](../docs/operations/link-optimization.md): `tools/maintenance/optimize-links.php`.
  `tools/maintenance/audit-links.php` používá stejný plán optimalizátoru pro aktuální sociální tabulky, vždy bez zápisu.
- [YouTube náhledy](../docs/operations/youtube-thumbnails.md): `tools/maintenance/youtube-thumbnail-cleanup.php`.
- [SQL přiřazení RSS zdrojů](maintenance/sql/bot-source-attribution/README.md).

Příkazy pro import, přípravu DB, údržbu dat a produktové rehearsal mají vedlejší
účinky; konkrétní argumenty a předpoklady určuje příslušný návod a implementace.
Nespouštěj celý adresář jako testovací sadu.

For a release, `php tools/release/build-update.php --version=X.Y.Z --both --output=dist/release-X.Y.Z`
prepares signed update/install variants from one compilation. `release/zip-timestamps.php`
and `release/publish-artifact.php` are internal build helpers, not standalone commands.

New 10.0.1 packages require completed TinyCat 9.3.1 or newer across all assemblies,
with `module_installations` absent. The builder
rejects older minimum versions and the retired `--legacy-upgrade` option.
`release-update-rehearsal.php --baseline-version=9.3.1 --direct-web --cached-autoload`
checks the successor against the completed bridge in a disposable MySQL database;
use its full candidate `--baseline-ref` before bridge publication. The 9.3.1 bridge
itself is also checked from completed 9.0.5. Older installations first follow the immutable
signed bridge chain described in the [update procedure](../docs/operations/updates.md#supported-update-baseline).
Before a historical update from 6.0.10, refresh inherited rescue launchers with
that installation's original CLI
(`php App/Console.php rescue`) and verify their `help`; see the
[operator prerequisite](../docs/operations/updates.md#retiring-the-autoload-facade).
Published migrations and local rollback backups remain intact.

`--product=vendor.product` a
`--active=id1,id2` určují vlastní identitu a výchozí aktivaci. Distribuce,
produkční CLI `App/Console.php`, migrace a rescue rollback mají společný
[provozní návod](../docs/operations/module-deployment.md). CLI je součást aplikace,
nikoli vývojových tools.

## Struktura

Samostatný modul sestaví `php tools/release/build-module.php
--module=App/Modules/Notes --version=1.0.0 --output=.work/releases/modules`.
Vstupem je přímý modulový adresář s manifestem; výstupem ZIP s inventářem,
checksumy a migrační historií. `--minimum-core` a `--minimum-php` deklarují
kompatibilitu. Instalaci přes administraci nebo `module-install` popisuje
[manuál autora](../docs/development/module-authoring.md#8-samostatný-instalační-zip).
Core bez volitelných modulů sestaví `build-update.php --assembly=core`;
explicitní `--active=` nastaví prázdný výchozí seznam aktivací.

| Složka | Obsah |
| --- | --- |
| `quality/` | Lint, styl, security a kontrakty UI a překladů. |
| `assets/` | Kompilace assetů, report a generátor UI inventáře. |
| `release/` | Build, podpisy, ověření, rehearsal a mazací manifest. |
| `data/` | Demo importér, jeho knihovny a kompatibilní alias seed. |
| `maintenance/` | Údržba dat a SQL přiřazení RSS zdrojů. |
| `performance/` | Obecné měřicí příkazy a podpůrné `lib/`. |
| `experiments/` | AJAX, kritické assety, dotazové experimenty a jejich společný transport. |

V kořeni zůstává stabilní `preflight.php` a tento rozcestník. Ignorovaný lokální
`captcha-test/` zůstává oddělený a není součástí verzovaných vývojových nástrojů.

[Audit nástrojů](../docs/audits/tools-2026-11-10.md) a
[inventář s daty a cílovými cestami](../docs/audits/tools-inventory-2026-11-10.json)
rozlišují aktivní soubory, historické postupy a experimenty. Přesuny do podsložek
jsou provedené; inventář uchovává původní cesty a doplněné současné umístění.
Historická Stage 8 sada a dokončený jednorázový úklidový skript byly odstraněny.
Staré browser experimenty zatím zůstávají k přezkoumání. `tools/data/seed.php` je
kompatibilní alias importéru.

The release update rehearsal accepts `--snapshot=/path/to/indexed-snapshot` to restore a supplied snapshot into its newly created temporary database instead of synthetic rows. The source snapshot and configured database are never modified. `--cached-autoload` enables CLI OPcache with timestamp validation disabled to exercise already loaded baseline code during replacement.

Development outputs use ignored `.work/`, separated from application `storage/`.
See [filesystem storage](../docs/development/storage.md#development-outputs).


### Status symbols

`php tools/assets/status-icons.php --write` refreshes the marked generated CSS-mask
section in the core UI tokens from the four canonical symbols in `App/Core/Ui/assets/icons.svg`.
Without `--write` it checks freshness. The existing UI-contract check also verifies
this output. Do not edit generated SVG mask data by hand. Runtime uses ordinary
CSS and needs no generator, JavaScript hydration or additional image requests.

### Verifying multiple application products

`php tools/release/verify-update.php DIRECTORY --product=vendor.application`
selects exactly one local update manifest for that product. Add `--fresh-install`
for its install variant. Product metadata is used only for discovery; successful
verification still requires the configured signing key, exact archive inventory
and the signed artifact filename. Several products may share a directory or a
GitHub release without adding product-specific branches to the verifier.
The [release procedure](../docs/operations/updates.md#product-update-channels)
requires core and Social assets for standard TinyCat releases.

The existing release update rehearsal accepts `--baseline-module=ZIP` with
`--product=tinycat.core` and optionally `--module-update=ZIP`. Add
`--baseline-module-active` to keep the published module active during the core
transition; omission explicitly exercises the deactivation workaround. Use the
active case for the 9.3.1 bridge and the following corrected core transition.
Replacement verifies matching runtime/assets and saved activation, alongside
independent latest-operation rollback. A failed core update reports its original
error and verifies rescue recovery before failing the rehearsal. ZIPs and data
are consumed only inside the disposable installation. See the
[upgrade sequence](../docs/operations/updates.md#upgrading-to-1000).
`--reject-artifact=PATH` additionally exercises a signed successor requiring a
newer baseline through the original updater before the ordinary rehearsal.
It must reject the jump without changing files, data, activation or journal.
