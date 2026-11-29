# Testy TinyCat

Archive filters MySQL ověřuje omezené stránky kořenů a přímých odpovědí diskuse,
plány dotazů včetně celkového počtu a skutečný souběh výběru s kontrolou
viditelnosti při hydrataci. Počet vrácených řádků není obecnou mezí počtu
prohlédnutých kandidátů, zejména při mnoha neaktivních autorech.

`tests/infrastructure/cache/settings-consistency.php` řídí skutečný souběh
SELECT → pozastavení čtenáře → commit a invalidace zapisovatele → cache fill.
Používá izolovanou MySQL databázi a worker; ověřuje filesystem
a dostupný skutečný Memcached. Včetně hlavního runneru potřebuje nejvýše tři
procesy. Nedostupný Memcached musí být uveden jako neprovedená větev.

`tests/domains/scheduler/file-recovery.php` ověřuje nezávislou fixture aktivního,
vypnutého a odinstalovaného vlastníka i chybějící manifest či již načtený provider.
Zahrnuje skutečnou retenci Socialu a úplné i částečné osiřelé branding sady
včetně ochrany čerstvých souborů. `tests/domains/users/public-profile-cache.php`
ověřuje, že cache pořadí uchovává jen ID a počty; bio, jméno, avatar, stav a role
se načítají z aktuálních účtových dat.

`tests/domains/accounts/avatar-storage.php` pokrývá současné ukládání avatarů,
fallback původních souborů, rychlé unikátní verze, rollback a tvrdé
ukončení před i po commitu včetně opakovaného orphan cleanupu. Připravený scénář
spouštěj cíleně přes hlavní runner; jeho registrace sama nedokládá průchod.

`tests/infrastructure/cache/settings-boot.php` ověřuje konfigurační fallback bez
DB před instalací i s pouhým příznakem dokončení. Provozní chybu spojení nebo SQL
nesmí zaměnit za platnou prázdnou cache. Ověřuje také zachování již načteného
requestového snapshotu a oddělení cold transakčních čtení bez úniku po rollbacku.

Instalační API regrese používá izolovanou kopii a dočasnou MySQL databázi.
Ověřuje skutečný přerušený tables krok, session/CSRF recovery, odmítnutí chybějícího
snapshotu a cizí DB, obnovu ze stdin bez session a opakování kroku. POSIX větev
navíc ověřuje obnovu konfigurace s původním módem `0640` po selhání admin kroku.
Windows větev používá nový izolovaný root s chráněným DACL a ověřuje celý
admin krok, obnovu i výsledná oprávnění souboru. Vyžaduje Windows PowerShell 5.1
a `proc_open`; nepřepisuje ACL pracovního checkoutu. Počítej i vnořené HTTP,
PowerShell a případný kompilátor .NET do limitu čtyř procesů; při jejich současném
běhu spusť přímo `php tests/release/installation-api.php` bez dalšího rodičovského
runneru.

Úzké Windows kontroly stejného vstupu lze spustit pomocí
`php tests/release/installation-api.php --configuration-only` bez DB, HTTP nebo
schématu. Pokrývají privátní staging `storage/updates/installation-private`,
výsledný DACL a identitu souboru, nepovolené ACE, výpadky před zápisem, po flush
i po přesunu, omezený vstupní protokol a chybějící platformní schopnosti.
`--configuration-capability-only` vybírá jen odmítnutí chybějícího helperu či
PowerShellu. Tyto scénáře nenahrazují úplný instalační API průchod.

POSIX větev je součástí existujícího Ubuntu 24.04 / MySQL 8.4 quality CI.
V izolovaném checkoutu s CI službou lze použít `cp tests/fixtures/config.ci.php
config.php` a `php tests/release/installation-api.php`. Nepřepisuj tím provozní
ani osobní konfiguraci. Lokální Windows průchod nedokládá POSIX garance.

Příkazy spouštěj z kořene repozitáře. `composer test` spouští explicitních
101 skupin přes [hlavní runner](run.php), včetně 40 frontendových scénářů.
`composer preflight` navíc přidává metadata, dependency audit, styl, lint,
PHPStan, překlady a repository security.

Hlavní runner nyní plánuje prověřené PHP skupiny souběžně. Výchozí
`--jobs=3` je horní mez počtu skupin, nikoli povolení spustit tři skupiny
s libovolným počtem workerů. Runner rezervuje proces pro sebe, započítává
zděděné rodičovské runnery a každá prověřená skupina deklaruje svůj proces
i nejvyšší počet souběžných potomků v
[seznamu souběžných skupin](support/parallel-groups.php). Přímý hlavní runner
má tři sloty pro skupiny a jejich workery; pod preflightem zbývají dva.
Například skupina se dvěma procesy může přímo běžet vedle jedné jednoprocesové.

Skupiny bez prověřené deklarace běží výhradně bez ostatních skupin. Platí to
zatím pro frontendový runner, instalační API, podepsaný lifecycle a update
rehearsal; jejich vnitřní scénáře se nemění. Test resources pracuje s vlastní
kopií zdrojů v `.work/`, takže jeho testovací manifesty nemění společný checkout.
Pořadí spuštění nezávislých skupin se může změnit; jejich sdílená příprava
assetů vždy doběhne před startem skupin.

```sh
php tests/run.php --jobs=3 --only=tests/quality/module-resources.php,tests/presentation/compiled-translations.php,tests/release/package-artifact.php
php tests/run.php --jobs=1 --only=tests/infrastructure/read-indexes.php,tests/infrastructure/settings-writes.php
composer preflight -- --jobs=3 --tests=tests/infrastructure/read-indexes.php,tests/infrastructure/settings-writes.php
```

`--jobs=1` zachovává postupné spouštění pro diagnostiku. Neplatná hodnota selže
před buildem. Deklarace, která se nevejde do rozpočtu rodičů, selže bez startu
workeru; spusť příslušný existující runner přímo. Po zjištěné chybě se
nespouští další skupiny; již běžící fixture
doběhnou včetně úklidu databází a cache. Každá skupina má vlastní log a zachovaný
stav PASS/FAIL/SKIP. Souběžné logy se vypisují po dokončení celé skupiny,
nepromíchávají se po jednotlivých řádcích. Report ponechává neprovedené skupiny
jako `not-run`; souběžné časy skupin se nepřičítají k času rodiče.

[Procesní regrese runneru](tools/parallel-runner.php) spouštěj přímo:
`php tests/tools/parallel-runner.php`. Řadič, driver a dva skutečné workery
využijí všechny čtyři procesní sloty; další rodičovský runner by tento rozsah
zúžil. Regrese ověřují překrytí bariérou mezi workery, rezervace slotů,
výhradní skupiny, zděděný rozpočet, oddělení cache, doběhnutí po chybě a reporty.
Záporné případy mají vlastní reporty; společný výsledek je v jejich
`.work/tests/parallel-runner-*/results.json`. Stejnou regresi spouští quality CI
samostatným krokem před zdrojovým ověřením.

Souběžný výběr všech 24 prověřených skupin 28. 11. 2026 prošel za 197,8 s
včetně úvodního asset buildu. Součet samostatných časů sourozeneckých skupin
v témže běhu je 254,1 s; jejich překrytí se proto nesmí vydávat za 254,1 s
celkového času. Jde o měření souběžného výběru, nikoli kontrolovaný sériový
benchmark ani nové měření celého preflightu. Report je v
`.work/tests/runs/20261128-223837-37a6c0d46b/report.json`; přeskok se týkal
nepodporovaného vytvoření symlinku ve Windows.

Pro výběr kontrol, pořadí cílených běhů, závěrečný preflight a postup po
selhání platí [postup testování během práce](../AGENTS.md#postup-testování-během-práce).
Závěrečný běh vyžaduje stabilní zdroje i vůči jiným vláknům; úpravy během
preflightu mohou znehodnotit výsledek a vyvolat zdánlivou chybu determinismu balíčků.

Runnery měří každou PHP skupinu, JS scénář a preflight krok. Výsledek je
v `.work/tests/runs/<run-id>/report.json`, průběžné události v `events.jsonl`
a výstupy v samostatných logách. Report obsahuje verze prostředí, otisk
zdrojů, časy, exit kódy, přeskoky i neprovedené položky. Čas rodičovské
skupiny zahrnuje její potomky; při součtu se nesmí započítat dvakrát.
`phase_timings` navíc obsahuje operace uvnitř skupiny. Podepsaný lifecycle
zaznamenává jednotlivé buildy, CLI a recovery workers bez ukládání jejich stdin
nebo privátních argumentů. Ani tyto časy se nepřičítají k času rodičovské skupiny.

`php tests/run.php --list` a `php tests/frontend/run.php --list` vypíšou ID.
Cílený běh používá `--only=ID1,ID2`, například
`php tests/run.php --only=tests/release/database-snapshots.php` nebo
`php tests/frontend/run.php --only=embed.cjs`. Zúžený běh není plný preflight.
Stejný výpis a výběr poskytuje `php tools/preflight.php --list` a
`php tools/preflight.php --only=preflight/phpstan-level-8`.
`composer preflight -- --tests=tests/domains/status/link-parser.php` spustí
všechny levné zdrojové kontroly a pouze vybrané PHP skupiny. Je to cílené
ověření s explicitně neprovedenými skupinami v reportu, nikoli celý preflight.
Stejný výběr nabízí ruční quality CI přes vstup `test_groups`; bez výběru
zůstává celý průchod. Pro izolovaný hotfix lze cílený rozsah použít jako
zdrojové ověření vydání podle [pravidel dopadu](../AGENTS.md#rozsah-ověření-podle-dopadu).
Výchozí rozsah je úplný release průchod aktuálního runtime a podporovaných
aktualizací. Výpis navíc označuje ruční kontrolu archivního reportu:
`php tests/run.php --only=tests/performance/performance-baseline.php`.
Ta ověřuje pouze zachované hodnoty ve statickém reportu 2.0.25, nikoli aktuální
aplikaci, proto není součástí `composer test` ani preflightu. Původní ID,
testovací soubor a historická data zůstávají dostupné. Report ji eviduje jako
nevybranou položku (`selected: false`), nikoli provedenou kontrolu.

PHP lint dávkuje stejné soubory po 16. Klientská assetová fixture sdílí
neměnný build jen uvnitř jednoho běhu; každý scénář má vlastní VM. Update
artefakt ověřuje determinismus proti nezávislému kombinovanému buildu,
fresh artefakt dál používá dva buildy. [Naměřené výsledky a omezení](../docs/audits/test-optimization-and-local-cleanup-2026-11-12.md).

Nativní validace formulářů připravuje minifikované klientské bundly z jediného
neměnného buildu pro celý scénář. Každá kombinace routy a jazyka má vlastní
PHP čtení; opakovaný anglický scheduler používá již načtený bundle. Všech
24 případů dál běží v samostatných profilech skutečného Chrome.
Jednotlivé lokální běhy 28. 11. 2026 naměřily 101,2 s před sdílením buildu
a 52,4 s po něm. Reporty jsou v `.work/tests/runs/20261128-213804-3a3d50f38d/`
a `.work/tests/runs/20261128-222219-5903810434/`. Nejde o opakovaný benchmark
ani o záruku stejné úspory v CI. Ukázkový cílený preflight s jednou regresí
parseru odkazů trval 23,8 s; report je v
`.work/tests/runs/20261128-222149-fd0254e9e1/`.

Dotyková popover matice zachovává 21 variant ve třech šířkách a dvou površích
(126 kombinací). Používá tři browserové kontexty podle viewportu. Každý scénář
načte nový dokument, který resetuje JavaScript a event listenery; před fixture
skripty se vyčistí local/session storage a před navigací cookies. Kontrola
čistého dokumentu odhalí únik stavu. Animace, dotykové ovládání, šablony a
všechny kombinace zůstávají součástí běhu.

Lifecycle modulů sestavuje u čtyř hlavních verzí pouze využité varianty:
první install a tři update ZIPy. Nevyrábí jejich čtyři nepoužité protějšky.
Samostatné balíčkové testy dál ověřují determinismus a `--both`; lifecycle
zachovává instalaci, aktivaci, chybné balíčky, cached provider, rollback i přerušení.
Izolovaný lifecycle produkt obsahuje dva skutečné jazyky (`en` a `cs`) a u
každé podepsané generace kontroluje jejich klientské katalogy. Jeho updaterové
scénáře tak opakovaně negenerují celou překladovou matici; kompletní zdrojové
katalogy a reálné balíčkové testy dál ověřují všech dvanáct jazyků. Ořez se
týká pouze pracovní kopie fixture, nikoli zdrojů nebo vydávaných artefaktů.
Jednotlivé lokální běhy 28. 11. 2026 naměřily pro tuto skupinu 573,8 s před
zmenšením jazykové fixture a 283,2 s po něm. Původní lifecycle scénáře zůstaly;
přibylo ověření dvou katalogů v každé podepsané generaci. Reporty jsou v
`.work/tests/runs/20261128-213804-3a3d50f38d/` a
`.work/tests/runs/20261128-224754-76c13d3e5e/`. Nejde o opakovaný benchmark;
úplný preflight nebyl kvůli této změně znovu spuštěn.

Tyto změny přípravy testů zatím nemají nové měření doby běhu. Dosavadní reporty
ze 17. 11. 2026 ukazují 228 s pro lifecycle, 196 s pro frontend (z toho 90 s
dotyková matice), 130 s update/rollback, 86 s API a 63 s izolovaný Blog.
Jde o dva navazující běhy po opravě testu, nikoli kontrolovaný benchmark nové sady.

Samostatný modul účtů ověřuje `php tests/domains/accounts/module.php`: instalaci,
start, API, HTML a build v kopii bez Users, Status a Bots.
Stejná fixture ověřuje také core schránku, obecný neprůhledný předmět, health
upozornění, fallback po vypnutí vlastníka a zachování dat při payload migraci.
Čisté core (8 tabulek) a doménové úložiště Socialu ověřuje
`php tests/domains/publishing/module.php` v izolované kopii. `social-boundaries.php` ve stejné složce
ověřuje sledování, sociální projekce a transakční úklid bez Notifications.
`php tests/release/module-lifecycle.php` sestaví podepsané core a volitelné
manifestové moduly; ověřuje fresh CLI, HTTP zdroje, aktivaci, neaktivní
upgrady, starého načteného poskytovatele, chybu migrace, přerušení a rollback.
`php tests/release/database-snapshots.php` ověřuje MySQL/MariaDB obnovu dat,
binárních hodnot, generovaných sloupců, FK, views a triggerů.

## Prostředí

Nezávislé cílené testy lze lokálně spouštět současně, nejvýše čtyři procesy
včetně vnořených workerů. Každý běh musí mít vlastní DB, cache, pracovní
adresář a report; HTTP workers také nekolidující porty. Nepředávej více
samostatným běhům společné `TINYCAT_TEST_REPORT` ani `TINYCAT_CACHE_DIRECTORY`.
Kontroly sdílející zapisované assety, balíčky či instalaci spouštěj postupně.
Runnery samy nadále zachovávají své pořadí; více úplných preflightů současně
nespouštěj. Výsledky každého cíleného běhu vyhodnoť samostatně.

Živá instalace pro běžné ruční a browserové ověření je **https://tinycat.test/**
v `E:/laragon/www/tinycat`, mimo tento checkout, nad existujícím Laragonem.
Změnu zdrojů před živým ověřením nejprve vědomě synchronizuj do této instalace;
nepřepisuj její konfiguraci, storage ani média. Ignorovaný checkout `config.php`
slouží jen CLI/testům a načítá údaje z externí konfigurace.
Nezakládej pro ni vlastní Apache/MySQL ani náhradní
server. MySQL fixtures používají stejnou službu, ale vlastní dočasné DB;
izolované HTTP workers vytvářejí jen konkrétní runnery podle potřeby scénáře.
Živá DB není fixture a označení `.test` neopravňuje k jejímu resetu.
Podrobnosti: [lokální prostředí a hranice izolovaných testů](../docs/development/local-environment.md).

- PHP 8.4 a Composer dev závislosti podle kořenového README.
- Jediný databázový backend je MySQL/MariaDB přes `pdo_mysql`.
  [Fixture helper](support/mysql.php) vytváří databáze `tinycat_test_*` na místní
  službě a uklízí pouze databáze, které sám založil. HTTP workers sdílejí
  privátní JSON descriptor v pracovním adresáři; nepřipojují se k živé DB.
- MySQL konfigurace a právo vytvořit izolovanou testovací DB pro MySQL a
  instalační regrese. CI používá [config.ci.php](fixtures/config.ci.php).
  Funkční instalační API test čeká na fresh tvorbu tabulek nejvýše 120 s;
  ostatní jeho HTTP requesty mají limit 30 s. Nejde o výkonnostní rozpočet.
- Node.js pro frontend; nativní scénáře navíc potřebují Chromium executable
  (`TINYCAT_TEST_CHROME`) nebo Playwright/WebKit (`TINYCAT_TEST_PLAYWRIGHT_MODULE`).
  Příklad instalace WebKitu je v [CI workflow](../.github/workflows/quality.yml).
- Další integrační požadavky jako GD/WebP, ZIP/Sodium či Memcached určují
  konkrétní skupiny. SKIP znamená neprovedenou kontrolu, nikoli ověřenou integraci.


## Hlavní oblasti

`tests/domains/scheduler/deployment.php` exercises deployment admission through
Runner, Execution, both CLI entries and the registered scheduler/admin/health API
handlers in child requests. It uses an isolated application copy and disposable MySQL databases with descriptors under
the development workspace. Two task workers prove concurrent different tasks,
per-task exclusion, deployment/snapshot/rollback exclusion and process-death
recovery. The runner plus fixture and workers use at most four processes; this
group does not start an HTTP server. Authorization remains covered by the HTTP
API contract group.

| Oblast | Vstup nebo umístění |
| --- | --- |
| Architektura a UI kontrakty | `tests/quality/` |
| API a veřejné routy | `php tests/http/api-contract.php`, `php tests/http/public-route-smoke.php` |
| Frontend | `php tests/frontend/run.php` |
| Vykreslování a překlady | `tests/presentation/` |
| Domény | `tests/domains/`: users, status, bots, search, moderation, security, health a scheduler. |
| Cache a síťová infrastruktura | `tests/infrastructure/`, včetně `cache/` a `network/`. |
| Assety | `tests/assets/` |
| Release, instalace a rollback | `tests/release/`, `tests/release/updater/` |
| Vývojové a údržbové nástroje | `tests/tools/` |

V kořeni zůstává pouze hlavní runner a tento rozcestník. Provedené
rozřazení popisuje [audit](../docs/audits/tests-2026-11-10.md) a
[inventář](../docs/audits/tests-inventory-2026-11-10.json).

PHP generátory a workers pro klientské testy jsou v `tests/presentation/fixtures/`,
JavaScript fixture v `tests/frontend/fixtures/`, HTTP router a data v
`tests/http/fixtures/` a zahrnované scénáře v `tests/http/cases/`.
Společná podpora patří do `tests/support/`; sdílená data a konfigurace do
`tests/fixtures/`. Výchozí seznam obsahuje 101 skupin a frontendový 40
scénářů. Nová skupina `tests/release/build-preparation.php` ověřuje životnost
cache, invalidaci, oba ZIP backendy a publikaci připraveného výstupu.
`tests/quality/module-catalog.php` ověřuje offline načtení metadat, závislosti,
hranice zdrojových cest a přechodovou registraci dnešních modulů.
`tests/quality/module-resources.php` ověřuje explicitní výběr překladů,
komponent a assetů, vyřazení nevybraných zdrojů, izolaci cache a shodu
výchozího buildu před a po změně sestavy.
`tests/quality/runtime-registries.php` ověřuje čisté definice úloh, údržby,
navigace a health; jejich vlastníky, vyřazení a minimální technický start.
Fixture `tests/fixtures/modules/minimal-boot.php` běží v samostatném procesu
s dočasnou databází MySQL. Nastavení fixture načte lokální přístup ke službě;
samotný runtime start nepřibírá lokální config ani sociální domény.
Historický performance baseline v `tests/performance/` je ruční kontrolou
archivních dat. Současné query budgets nad živými testovacími dotazy ověřuje
`tests/performance/hot-read-query-budgets.php` ve výchozím průchodu.

## Samostatné kontroly a pomocné soubory

`php tests/performance/mysql-tag-window.php --config=/private/performance/config.php`
ověřuje tagové dotazy na připravené izolované `tinycat_perf_*` databázi.
Není součástí hlavního runneru; předpoklady stanoví test a
[standard dotazů](../docs/contracts/query-selection-standard.md).

`tests/security/` je nyní ignorovaná lokální sada, kterou čistý klon neobsahuje.
Má vlastní návod a není součástí hlavního runneru; její starší API scénáře
vyžadují revizi před zapojením do CI.

Nespouštěj každý PHP/JS soubor jako samostatný test. Část souborů tvoří routery,
workers, generátory fixture a zahrnované scénáře; jejich konzument určuje vstupy
i životní cyklus. Zachovej izolaci cache z `support/cache-isolation.php` a oddělené
testovací databáze. Pro změny UI platí také testy uvedené v závazných
[modal](../docs/contracts/modal-contract.md) a
[popover](../docs/contracts/popover-contract.md) kontraktech.

`tests/quality/module-pilot.php` ověřuje svislý pilot z
`tests/fixtures/modules/notes/`: explicitní aktivaci, vlastní schéma a migrace
na MySQL/MariaDB, skutečné HTTP/CSRF a identitu, sdílené vykreslování, assety,
překlady, běh úlohy a deaktivaci se zachováním dat. Worker a modul jsou fixture,
ne další produkční aplikace.

`tests/domains/users/account-lifecycle.php` ověřuje minimální schéma účtů,
vybrané účastníky životního cyklu včetně manifestu, vlastnictví publikačního
úklidu, transakční rollback a souborové efekty až po commitu.

`tests/domains/accounts/identity.php` ověřuje autentizaci nad samotnými účty,
skutečné HTTP sessions, CSRF, oprávnění a přihlašovací cookie včetně starého
formátu, expirace a změny hesla. Izolovaný worker je v
`tests/fixtures/accounts/identity-worker.php`; nespouští se jako samostatný test
a nezavádí produkční endpointy.

`tests/domains/accounts/onboarding.php` ověřuje registraci a obnovu pouze nad
účty a resetovacími tokeny, společnou validaci, schvalování, expiraci,
jednorázové použití a rollback tokenu při chybě zápisu hesla. Doručení je
testovací callback; neodesílá skutečné e-maily. Kontroluje i datumovou politiku
bez Settings a kompatibilní vstupy Users. HTTP ochrany dále pokrývá API sada.

`tests/domains/accounts/profile.php` ověřuje profilové zápisy nad samotnou
tabulkou účtů: oprávnění, povolená pole, částečné požadavky, locale, bio,
e-mailové preference, změnu vlastního hesla a odmítnutí zastaralého hashe.
Prokazuje běh bez Users, HTTP requestu/session a sociálních služeb.

`tests/domains/accounts/administration.php` ověřuje administrativní zápisy,
reset hesla, role a stavy, ochranu nejstaršího administrátora a opakovanou
kontrolu dříve připravených dat v transakci. Běží jen nad `users`; integraci
se soubory avatarů a rollback při SQL chybě dále pokrývá HTTP API sada.

`tests/domains/accounts/avatars.php` kopíruje aplikaci bez `App/Modules/Users` do
izolovaného workspace a ověřuje účtové resources, SVG, cache hlavičky,
skutečný multipart upload, CSRF, limiter a souborový rollback. HTTP worker
`tests/fixtures/accounts/avatar-worker.php` používá jen tuto kopii; nespouští
se samostatně a nevystavuje produkční routy. Vyžaduje GD/WebP a cURL.

Development outputs use ignored `.work/`, separated from application `storage/`.
See [filesystem storage](../docs/development/storage.md#development-outputs).

`tests/infrastructure/read-indexes.php` verifies current account/inbox indexes,
stable ordering and recipient isolation on disposable MySQL databases. Historical
version-two upgrade scenarios are no longer part of preflight. Notification polling
regressions cover state-only reads, bounded previews, mutation races, focus and
timer disposal in `notifications-state.cjs` and the native popover touch scenario.

## Update baseline

Produkční baseline této etapy je dokončená 9.0.6. Výchozí preflight již
nespouští převody starých globálních tabulek, historických avatarových schémat,
numerických tagů, botích intervalů ani assetový reader bridge. Doménové fixture
vytvářejí současné tabulky přímo; aktuální schéma moderace ověřuje
[test schématu](domains/moderation/schema.php). Atomické zápisy nastavení a
invalidaci cache zachovává [infrastrukturní test](infrastructure/settings-writes.php).

Deklarovaná minimální podporovaná aktualizace runtime zůstává 9.0.5.
[Update rehearsal](release/update-rehearsal.php) proto dál ověřuje podepsaný update
z této baseline, opakování, obnovu po přerušení a přesný rollback; parametr
`--baseline-version=9.0.6` vybírá dokončenou aktuální verzi. Již načtené původní
PHP třídy zůstávají součástí rehearsal. Výstupy jsou v izolovaných instalacích.

[Test migračního journalu](infrastructure/migrations.php) vlastní jediný průchod
společné fixture: čtení původních dlouhých verzí, konfliktní historii, transakce
a odmítnutí nepodporovaného stavu před změnou dat. Checkpoint fixture zachovává
porovnání současného schématu s dokončenou podporovanou 9.0.5, původní identitu
a checksumy migrací i data vypnutých vlastníků. Archivní publikované soubory
se nemění.

`tests/domains/status/write-concurrency.php` uses a disposable MySQL database,
an isolated runtime/media copy and one child worker to exercise replace/replace,
replace/delete, image removal/edit, delete/edit and ownership changes. The worker
starts with an older repeatable-read snapshot; both row and image references must
be rechecked with current locking reads. Parent and worker use at most three
processes including the main runner. `write-path-integrity.php` additionally
injects inbox-write and after-commit delivery failures into real status actions.

Rate-limit regressions in `tests/domains/security/rate-limiter.php` cover
transactional success quotas, request-scoped reputation queries, guest search
without CAPTCHA, and session-independent autocomplete. The MySQL limiter group
uses a disposable `tinycat_quota_*` database and one child worker to verify that
a concurrent reservation with an older snapshot cannot exceed the last slot;
rejected writes roll back. It never changes the live application's counters.

Avatar regressions cover current immutable storage, preserved existing upload
references, rollback on write failures, process-death recovery, concurrent row
locking, Unicode/XML initials and immutable name URLs. HTTP tests retain
upload/removal, authorization, CSRF and image validators; the retired appearance
PATCH endpoint must remain absent.

`tests/infrastructure/exports.php` verifies structured PDF/CSV/XLSX generation,
private output lifetimes, references and binary HTTP downloads in an isolated
core copy. Its single HTTP fixture worker is `tests/fixtures/exports/http-worker.php`;
the group stays exclusive (no audited parallel reservation). It uses no database
or live installation. Representative PDF/XLSX files remain under its `.work/tests/exports-*`
workspace for independent reader and visual checks.
