# Živé lokální prostředí v Laragonu

## Zapojení instalace

Společná testovací instalace **https://tinycat.test/** má DocumentRoot
`E:/laragon/www/tinycat`. Checkout `C:/Users/Nikola/Documents/tinycat`
obsahuje zdroje a vývojové nástroje. Existující Laragon poskytuje Apache,
PHP, MySQL a lokální HTTPS; pro běžné ruční a browserové ověření nezakládej
paralelní stack ani náhradní `php -S`.

Vhost je v `E:/laragon/etc/apache2/sites-enabled/tinycat.test.conf`.
Při diagnostice ověř aktuální cesty a verze služeb, porty 80/443 a 3306,
DocumentRoot a důvěru certifikátu. Webovou konfiguraci PHP nelze odvozovat
jen z `php --ini` pro CLI. Lokální výkonové limity nejsou požadavky produkce;
CLI OPcache ponech vypnutý pro testy přepisující PHP fixture.

## Cesty a konfigurace

| Účel | Umístění |
| --- | --- |
| Živý runtime, konfigurace a média | `E:/laragon/www/tinycat` |
| Živá cache, updater a Apache logy | `E:/laragon/www/tinycat/storage` |
| Živé feedy, konfigurace a cache | `E:/laragon/www/tinycat/feeds` |
| Výchozí cache vývojového CLI | `E:/laragon/tmp/tinycat-development-cache` |
| Vývojové reporty, nástroje a klíče | `.work/` v checkoutu |

Ignorované `config.php` a `feeds/config.php` v checkoutu jsou lokální CLI/test
odkazy na externí konfigurace. Nepatří do distribučního balíčku ani do Gitu.
Testovací `TINYCAT_CACHE_DIRECTORY` má přednost před výchozí vývojovou cache;
žádný test nesmí používat cache živé instalace. Vývojové výstupy ukládej podle
[pravidel storage](storage.md#development-outputs).

Historické zálohy přesunu jsou mimo runtime v
`E:/laragon/backup/tinycat-relocation-20261112` a
`C:/Users/Nikola/AppData/Local/TinyCat/relocation-backup-20261112`.
Konfigurační zálohy Laragonu jsou také pod `E:/laragon/backup/`.
Nejsou to disposable cache; jejich stáří neopravňuje k odstranění.

## Synchronizace zdrojů na živou instalaci

Úprava souboru v checkoutu sama nezmění `tinycat.test`. Po každém uceleném
funkčním kroku přenes odpovídající runtime změny do externí instalace a ověř, že web opravdu
načítá novou verzi. Pro související změnu modulu přenes společně PHP, manifest,
šablony, překlady a assety; zachovej konzistentní výběr modulů. Kanonické
`modules/<Name>/` mapuj na `E:/laragon/www/tinycat/App/Modules/<Name>/`;
kořenové `modules/` ani přípravný nástroj do instalace nekopíruj.

Synchronizace nesmí přepsat živý `config.php`, `feeds/config.php`, `storage`,
`uploads` ani `feeds/var`. Nekopíruj `.git`, `vendor`, testy nebo dev nástroje
do webu. Nepoužívej zrcadlení celého kořene s mazáním cíle. Mazání nahrazených
runtime souborů musí vycházet z konkrétní změny nebo updateru.
Provozní CLI spusť z externí instalace; vývojový checkout není provozní root.

Při nutné změně vhostu nejprve zálohuj konfiguraci, ověř ji pomocí Apache
`-t` (jen kontrola syntaxe) a použij existující správu Laragonu. Laragon
dokumentuje [CLI reload](https://laragon.org/docs/cli), ale návrat příkazu
nenahrazuje kontrolu, že služba skutečně běží a odpovídá doména.
Další instanci Apache/MySQL nespouštěj.

## Běžné ověření

1. Ověř dostupnost existující instalace. Například v PowerShellu:

   ```powershell
   curl.exe --silent --show-error --connect-timeout 5 --max-time 20 --output NUL --write-out "%{http_code}\n" https://tinycat.test/
   Get-Command php
   php --ini
   ```

2. Browserové ověření otevři na `https://tinycat.test/` a požadované routě.
   Kontroluj skutečný výsledek UI, konzoli, HTTP odpovědi a načítání assetů.
   Při změně instalace nebo transportu zahrň chování přes Apache a `.htaccess`.
3. Při nedostupnosti nejprve zkontroluj stav Laragonu, obsazení portů,
   DocumentRoot, HTTPS a příslušné logy. Nenahrazuj chybující zapojení
   paralelním serverem, který by problém pouze obešel.
4. Používej ověřené HTTPS. Případnou chybu důvěry lokálního certifikátu
   diagnostikuj; nevypínej ověřování TLS jako výchozí nastavení nástrojů.

## Izolované automatizované testy

Živá instalace a deterministická fixture mají odlišný účel:

- MySQL scénáře se připojují ke stávající službě Laragonu a vytvářejí vlastní
  dočasnou databázi. Nestartují další MySQL daemon a nepoužívají živou DB jako
  náhradu fixture. Přihlašovací údaje se nevypisují ani necommitují.
- Doménové testy používají vlastní dočasné databáze MySQL. Runnery a data zůstávají
  oddělené od skutečné konfigurace, médií a účtů v `tinycat.test`.
- Existující API, instalátorové, produktové a recovery testy mohou přes své
  runnery spustit dočasný PHP HTTP worker nebo statický fixture server,
  pokud scénář vyžaduje vlastní router, proces, prázdnou DB či oddělené zdroje.
  Worker se po testu ukončí; neinstaluje se kvůli němu další Apache/MySQL.
- Rychlé ověření již běžící aplikace samo o sobě takovou izolaci nevyžaduje.
  Nový test musí mít konkrétní důvod pro vlastní server i novou kopii aplikace.

Spouštěj příslušné [existující runnery](../../tests/README.md) a zaznamenej,
která část proběhla na živé instalaci a která nad izolovanými fixtures.
Výsledek jednoho prostředí automaticky neprokazuje funkčnost druhého.

## Sestavení assetů při vývoji

Po změně klientských zdrojů, komponent nebo překladů synchronizuj související
runtime soubory a spusť `php App/Console.php assets` v externí instalaci.
Příkaz připraví a publikuje společnou generaci přes standardní zámek, údržbu,
zálohu a journal. Při selhání použij standardní obnovu deploymentu.

HTTP pouze čte instalovaný `assets/build/manifest.json`; chybějící či neplatný
build neopravuje a nenabízí zdrojový fallback. Nemaž manifest ani kompilované
katalogy jako způsob zapnutí vývojového režimu. Po sestavení ověř načtené URL
pod `/assets/build/`, také po změně aktivace modulů. Podrobnosti jsou ve
[sdíleném vykreslování](partials.md) a [module deployment](../operations/module-deployment.md).

## Instalace a data

Doména `.test` není souhlas k resetu. Stávající instalace má svou konfiguraci,
účty a média. Bez zadání reinstalace neměň její DB připojení, nemaž tabulky
a nespouštěj nad ní fresh-install, obnovu snapshotu ani rollback fixture.

Požadavek na novou instalaci nebo update musí určit, zda jde o tuto sdílenou
instalaci, nebo o prázdnou izolovanou sestavu. Zachovej odpovídající zálohu
a ověř výsledek na cílové doméně. Používej společné instalační a aktualizační
vstupy podle [module deployment](../operations/module-deployment.md) a
[aktualizačního postupu](../operations/updates.md).
