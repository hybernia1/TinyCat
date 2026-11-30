# TinyCat: práce v repozitáři

TinyCat je self-hosted modulární aplikace v PHP 8.4 s MySQL/MariaDB,
serverovým HTML a lehkým JavaScriptem. Produkce nepotřebuje Composer balíčky
ani npm; Composer slouží vývojovým kontrolám. Frontendové testy používají Node
a některé také Playwright. Začni [README](README.md),
[dokumentací](docs/README.md), [přehledem nástrojů](tools/README.md)
a [testovací sadou](tests/README.md).

Jediný podporovaný databázový backend je MySQL/MariaDB přes `pdo_mysql`.
SQLite se nepoužívá v runtime ani v testech; databázové fixture mají vlastní
dočasné databáze na existující službě MySQL. Publikované migrační soubory
a historické reporty mohou obsahovat staré větve SQLite a zůstávají neměnné;
nejsou důvodem k obnovování jeho runtime podpory.

## Core / Modules

`App/Core/` poskytuje mechanismy a kontrakty. `App/Modules/<Name>/` vlastní
konkrétní funkci od registrace po data a UI. Vrstva `Composition` ani
produktové aplikační starty neexistují. Konfigurace instalace vybírá moduly,
nikoli PHP adaptéry propojující domény.

V repozitáři jsou kanonické zdroje referenčních modulů v `modules/<Name>/`,
Social tedy v `modules/Social/`. `App/Modules/<Name>/` je instalační a runtime
cesta; zdejší vývojová kopie je ignorovaná Gitem. Upravuj kanonické zdroje,
ne tuto kopii. `php tools/modules/prepare.php` připraví kopii pro stávající
loader, testy a nástroje; odmítne přepsat nezávislé lokální změny a nikdy
nepracuje s instalovaným deploymentem. Testovací runnery a ne-core distribuční
buildy přípravu provedou samy. Výchozí core build zdroje modulů nepotřebuje.
Při synchronizaci na lokální web mapuj `modules/<Name>/` na
`E:/laragon/www/tinycat/App/Modules/<Name>/`. Kořenové zdroje `modules/` ani
vývojové nástroje nekopíruj do produkční distribuce.

- Povinný framework registruje `Core/services.json` přes `Core/Runtime/Framework`
  bez modulových manifestů a aktivačních přepínačů. Identita, pošta,
  notifikace, nastavení, plánovač, diagnostika, instalace a aktualizace patří do core.
- `Modules/Social` je jeden modul, nikoli skupina zapínatelných částí. Jeho jediný
  manifest a `src/Module.php` vlastní registraci profilů, statusů, moderace,
  hledání, automatizace a veřejné prezentace. Nové moduly dodržují
  [kontrakt modulu](docs/contracts/module-contract.md).
- Dostupnost modulů určuje metadata-only inventář `App/Modules/*/module.json`,
  společný pro runtime a build. `App/modules.php` vybírá výchozí aktivaci zdrojů;
  instalace má explicitní aktivační stav. Nalezení složky modul nikdy nezapíná
  ani nespouští jeho PHP. Loader ověřuje metadata, závislosti a vlastnictví.
- ZIPy a výslovně aktivované lokální složky eviduje `App/module-packages.json`.
  Chybějící zdroje nemažou data ani evidenci; runtime pozastaví chybějící moduly
  a jejich závislé části, správce zůstává použitelný. Instalace a aktualizace používají společný updater, zámek,
  journal a zálohu; první nahrání modul nezapíná ani nespouští jeho PHP.
- Blog je odstraněn z aktuálních zdrojů. Nevracej jej jako skrytý modul ani jako
  testovací aplikaci; obecné kontrakty ověřují malé nezávislé fixture.
  Publikované releasy a historické audity zůstávají neměnné.
- Každý funkční modul má `src/`, `templates/`, `lang/`, `assets/`, migrace
  a registrační vstup v jednom `App/Modules/<Name>/`. Kontrakty jsou
  v `Core/Modules`, technický start v `Core/Runtime`.
- Registrace neprovádí SQL, session, DDL ani provozní vedlejší efekty.
  Provozní callbacky zůstávají lazy; instalace a migrace jsou explicitní.
- Core/Identity včetně účtového API a prezentace funguje bez sociálních zdrojů
  a tabulek. Kontrakt rozšíření vlastní Core/Identity, implementaci přispívající
  modul. Nainstalovaní neaktivní vlastníci
  dat se dál zapojují do úklidu při odstranění účtu.
- Core/Discovery hostuje hledání a sitemap; aktivní vlastníci přispívají
  lazy `SearchSource` a `SitemapSection`. SQL, viditelnost a kanonické URL
  patří vlastníkovi. Nepřidávej seznam domén do core ani glob discovery.
- Core/Tasks vlastní registraci, parametry, běh, souběh, zámky, plánování,
  persistentní historii v `scheduler_runs` a společné API/administraci úloh.
  Scheduler je vnitřní mechanismus Tasks, nikoli samostatná aplikace.
  Health vlastní sondy, vyhodnocení a upozornění; diagnostika `site-health`,
  `cleanup` a modulové importy jsou konkrétní úlohy stejného kontraktu.
  CLI nesmí obejít runner. Historii čti přes Tasks; výsledky pro společný detail
  dodává lazy callback definice jako `details` (název, volitelný stav a řádky
  hodnot). Tasks používá existující společný modal a `ui/detail-table` bez znalosti
  konkrétní úlohy. Health nemá vlastní komponentový katalog ani assetovou registraci.
- Core nemá univerzální obsah, komentáře, tagy ani média. Social vlastní
  `social_posts` a vlastní diskuse,
  reakce, tagy, odkazy a média. Domény mají nezávislé číselné prostory a FK.
- `Core/Text`, `Core/Links`, `Core/Feeds` a `Core/Files` poskytují mechanismy
  bez doménového SQL; `Core/Ui` sdílenou prezentaci. Zachovej atomické zápisy,
  viditelnost, stabilní kurzory a mazání souborů až po commitu. Reference souborů
  deklaruje `ProvidesFileReferences`, i pro nainstalované vypnuté vlastníky.

- `Core/Modules/Resources` poskytuje tentýž výběr runtime i buildu. Klientské
  závislosti a překladové kanály deklarují vlastní modulové manifesty.
- Sdílenou prezentaci poskytuje `Core/Ui/Page`. Moduly vlastní obsah a komponenty,
  nikoli globální téma. Volitelné veřejné layouty jsou samostatné v `App/Themes/`;
  bez vybraného tématu se použije core rám. Homepage a dashboardy
  přispívají pojmenovanými definicemi; `/` a `/admin` vybírá core.
  Core musí fungovat i po vypnutí všech funkčních modulů.
- Společný HTML dokument, head, metadata, jazykové a consent UI vlastní Core/Ui;
  HTTP chyby a fallback Core/Runtime, locale URL Core/Http. Vlastníci deklarují
  `LocalizedRoute` včetně povolených query parametrů. Informační stránky a technický
  dashboard hostuje core; moduly připojují lazy `InformationSection` a `DashboardWidget`.
- Stejné číselné ID v různých doménách není stejný objekt. Dotazy, exporty
  a údržba používají tabulky příslušného vlastníka.
- `Core/Feeds/FeedParser` čte RSS, Atom a JSON Feed bez publikačních pravidel.
  Zachovává obsah a formátová metadata; neodstraňuje odkazy ani redakční dovětky.
  Importní průchod, zdroje, GUID, přílohy a WordPress obohacování vlastní
  `Social/Bots`; přípravu sociálního textu vlastní `Social/Posts`.
  Náhled neclaimuje GUID ani nemění plánování. Zápis publikace a úspěšného GUID
  je atomický; ruční import používá Core/Tasks.
- Core poskytuje lexikální práci s textem a URL. Publikační renderování,
  kontext příspěvku a komentáře i textové politiky vlastní modul.
  Core URL parser zachovává query data a nezná poskytovatele ani publikační limity.
  Social vlastní tracking filtry, poskytovatele, přehrávače, hashtagy, emotikony,
  jejich rozložení a historii komentářů. `Social/Posts/PostCreation` vlastní společnou přípravu textu;
  importní redakční čištění zůstává v Bots a nepoužívá se na ruční příspěvky
  ani komentáře. Textové registry ani callbackové politiky se neregistrují.
  Core avatary přijímají kanonická data identity; mapování doménových SQL projekcí
  provádí jejich vlastník. Cache náhledů odkazů včetně variant a úklidu vlastní Social.
  Pravidla URL a UTM vlastní každý modul; core poskytuje parser a aplikaci pravidel.
  Publikační a diskusní UI v `App/Modules/Social/assets/content` vlastní Social;
  zachovaná ID `publishing.*` nejsou core služba ani samostatný modul. Core/Ui
  poskytuje pouze obecné formuláře, dialogy a vykreslovací mechanismy. Výstupní RSS
  prezentuje `Core/Ui/Rss` včetně HTTP odpovědi; modul dodává finální metadata,
  absolutní URL a autorizované položky. Vstupní feedy parsuje `Core/Feeds/FeedParser`,
  oEmbed hostuje `Core/Discovery/Oembed` pro lazy `EmbedSource` vlastníka;
  JSON/XML odpověď prezentuje `Core/Ui/Oembed`. Modul dodává dostupný objekt,
  jeho typ a obsah vložení; core nevybírá sociální objekt ani jeho šablonu.

- Nastavení, jejich popisky a `resources.emails` patří vlastníkům.
  Prezentaci editoru core odvozuje z lazy `SettingsSection`; nepřidávej druhou
  registraci polí a popisků v JavaScriptu ani seznam modulů do core.
  Společný renderer pošty je v core. Volitelný detail komponenty připojuj přes
  `componentExtensions`, ne povinným importem z nepovinného modulu.
- Distribuční profily jsou data vlastněná manifestem. Core deployment, updater
  a snapshoty sdílejí zámek, údržbu, journal a obnovu. Publikované migrační
  soubory a checksumy zůstávají neměnné.
- `Core/Support/Config` je čistý vstup před DB. Cache a překladač neimportují
  Settings; Core/Settings přispívá vlastní provozní politiky.
- Sdílené HTTP, DB a technické služby patří do Core; nevytvářej jejich druhé
  implementace. Zachovej kanonická aktivační ID, ID úloh a migračních streamů,
  podporované aktualizace a rollback. Core neobsahuje seznam částí Socialu ani Blogu.
- Runner, historie, kontext a údržba jsou v `Core/Tasks`, store v
  `Core/Settings` a SMTP v `Core/Mail`. Používej jejich kanonické názvy;
  staré modulové názvy jsou kompatibilní aliasy, nikoli další implementace.
  Doménový detail úlohy, dočasné adresáře, config overrides a definice řazení
  vlastní příslušná funkce; registrace jejich callbacky nevyhodnocuje.
- Obecná schránka je v `Core/Notifications`, diagnostika v `Core/Tasks/Health`.
  Sociální předměty a události vlastní Social/Posts; core nečte tabulky publikací
  kvůli notifikacím. Typy, hydratace a odkazy jsou lazy příspěvky vlastníků.
  HTTP tok drží `Core/Runtime/HttpKernel`, `Core/Ui/Platform` jako `tinycat.core` poskytuje úzkou `HttpPolicy`; Social dodává lazy `PlayerOrigins` přes `Contributions/Registries`.
- Doménové testy patří do `tests/domains/`, helpery do `tests/support/`
  a fixture/workers do `tests/fixtures/`. Workers nejsou samostatné testy.

Pro nový modul začni [manuálem tvorby modulů](docs/development/module-authoring.md).
Podrobnosti: [core a moduly](docs/development/core-and-modules.md),
[doménová data](docs/development/domain-storage.md),
[transport](docs/development/modules.md) a [storage](docs/development/storage.md).

## Kontrakty změn

- Dodržuj [HTTP API](docs/reference/api.md): společná JSON obálka, serverová
  autorizace a CSRF, kanonická data a oprávnění. Doménové resources nevracejí
  HTML, komponentové definice ani překladové identifikátory.
- Počáteční HTML a AJAX obsah sdílejí komponentové definice; nevytvářej druhou
  ruční implementaci stejného UI. Platí [UI konvence](docs/contracts/ui-conventions.md)
  a [pravidla administrace](docs/contracts/admin-ui-conventions.md).
- Pro všechny dialogy včetně nových záznamů a čtecích detailů platí
  [kontrakt modalů](docs/contracts/modal-contract.md). Resource načítej na
  vyžádání společným loaderem z autorizovaného JSON endpointu. Nepřidávej
  skryté modaly ani formulářové šablony; nevytvářej je při inicializaci,
  hydrataci či obnově seznamu. Potvrzení a náhledy používají společnou factory.
  Refresh nesmí přepsat koncept. Rám, historie, validace, fokus a zavírání
  patří společné vrstvě.
- Nabídky a filtry dodržují [kontrakt popoverů](docs/contracts/popover-contract.md):
  `TinyCat.popovers`, povrch `.popover-panel`, společné otevírání, zavírání
  a pozicování. Rozměry variant nastavuj sdílenými CSS proměnnými.
- Text příspěvků respektuje [textový kontrakt](docs/contracts/post-text-contract.md);
  ruční publikování, API a botí import používají společnou přípravu textu.
- Seznamy a hledání respektují [výběr a stránkování dat](docs/contracts/query-selection-standard.md).
  Zachovej viditelnost, filtry, stabilní kurzory a query budgets.
- Překlady vlastní moduly. Zachovej paritu jazyků, parametrů a plurálů i explicitní
  klientské závislosti podle [překladového kontraktu](docs/contracts/translations.md).
  Generované katalogy ani assety neupravuj ručně.

## Data, migrace a aktualizace

`config.php`, klíče, `storage/` a `uploads/` obsahují lokální
konfiguraci nebo data. Ignorování Gitem není souhlas k odstranění. Při úklidu
rozlišuj pracovní artefakty, aktivní závislosti, zálohy a média. Nepoužívej
plošné mazání ignorovaných souborů. Testovací data a reporty drž odděleně
od provozní instalace. Tajné hodnoty nevypisuj ani necommituj.

Publikované migrace a jejich checksumy neměň; změnu schématu řeš novou migrací
a odpovídajícím aktuálním instalačním schématem. Zachovej podporované aktualizace,
podpisy, manifesty, zálohy a rollback podle [návodu](docs/operations/updates.md).
Staré položky mazacího manifestu mohou být nutné pro update podporované verze.

Dokončená podporovaná verze může stále obsahovat migrační historii starších
vydání. Historické pole verze může být celý název migrace, například
`20260801_profile_links_and_legacy_cleanup`, nikoli SemVer do 32 znaků.
Update testuj i s touto historií a původními PHP třídami již načtenými v updateru;
čerstvá instalace stejné verze není náhradou tohoto scénáře.
Při změně PHP API modulů nezvyšuj současně API interních metadat frameworku:
původní updater může po výměně souborů znovu číst `Core/services.json` svým
již načteným parserem. Funkční manifesty mají API 2, interní metadata frameworku
ponechávají formát 1 / API 1; evidenci starších balíčků čti bez spouštění jejich PHP.

Současné vývojové zdroje přijímají pouze dokončenou 9.0.5 a novější bez tabulky
`module_installations`. Samotné číslo 9.0.5 nedokládá dokončený přechod: updater
mohl držet starší PHP třídy v paměti. Zbylou tabulku nejprve řeš explicitním
lifecycle původních zdrojů 9.0.5 s databázovým snapshotem; nekonzistentní stav
obnov, neadoptuj jej a tabulku nemaž ručně. Současný runtime zbytek odmítá
před změnou schématu a přechod již neprovádí. Čerstvá instalace retirement
záznam nepotřebuje. Starší weby nejprve projdou neměnným podepsaným řetězcem
až na 9.0.5. Instalace 6.0.10–8.0.13 nejprve převádí reader bridge 8.0.14, který přijímá nová
HTTP metadata modulů před jejich vynucením. Starší podporované weby nejprve
převádí neměnný podepsaný release 6.0.10 přes jeho podporované předchůdce.
Historické kroky zachovej; bridge 9.3.1 ověřuj z dokončené 9.0.5 a publikovanou
10.0.1 z dokončené 9.3.1. Nový major ověřuj z dokončené 10.0.1 s aktivním
publikovaným modulem. Původní asset worker 10.0.0 neumí po změně PHP API modul
pozastavit; nový major proto vyžaduje 10.0.1 podepsaným minimem ještě před změnou
souborů. Neobnovuj kvůli tomu legacy parser. Bridge 9.3.1 opravuje původní
asset worker před změnou modulového kontraktu; současný core legacy manifesty nečte.
Před historickým updatem z 6.0.10 obnov privátní rescue launcher
příkazem `php App/Console.php rescue` a ověř jeho `help`; starší launchery ve
storage mohou stále načítat odstraněné `App/autoload.php`. Publikovaný updater
tuto podmínku nevynucuje. Externí skripty načítají přímo core runtime loader.
Archivní SQL slouží ověření historie; nevracej kvůli němu odstraněné runtime adaptéry.
Archivní migrační prefix může ve formátu 4 nést původní ID, pořadí a checksum
s explicitním `file: null`. Vyžaduje samostatnou spustitelnou fresh baseline;
stav pod archivovaným prefixem se odmítá před změnou dat či souborů.
Historický přechod formátů a jeho aktualizační řetězec zachovává
[aktualizační postup](docs/operations/updates.md).
Neměň journalové záznamy. Aktuální fresh baseline neřetěz s historickými datovými převody. Při odstranění
adaptéru prověř také nepřímá `require` z instalačních snapshotů.

## Lokální prostředí

Živá testovací instalace je **https://tinycat.test/** v samostatném adresáři
`E:/laragon/www/tinycat`, obsluhovaná existujícím Laragonem. Tento repozitář
obsahuje zdroje, není DocumentRoot webu. Změna zdrojů se na web nepropíše
automaticky. Během vývoje průběžně synchronizuj odpovídající runtime změny
z repozitáře přímo do `E:/laragon/www/tinycat`, aby uživatel viděl aktuální
průběh na `https://tinycat.test/` a mohl jej korigovat. Synchronizuj po každém
uceleném funkčním kroku, ne až před závěrečným ověřením; jde o trvale schválený
vývojový postup bez dalšího potvrzování. Přenášej konzistentní související
soubory a potřebné assety. Změny DB prováděj přes standardní migrace/lifecycle.
Nepřenášej místní konfiguraci, storage, uploads, testy ani dev závislosti.
Změna `App/Core/Support/Version.php` mění také identitu assetů. Při její
synchronizaci ihned přegeneruj assety standardním `php App/Console.php assets`
v externí instalaci a ověř HTML i JSON; samotné funkční API neodhalí staré assety.
Nikdy nezrcadli celý repozitář přes živou instalaci s mazáním cíle.
Živé CLI operace spouštěj v externí instalaci, aby pracovaly s jejími cestami.
Ignorovaný `config.php` v repozitáři je pouze CLI/test odkaz na externí
konfiguraci; vývojový cache jde mimo repo a respektuje izolaci testů.

Pro ruční, browserové a integrační smoke
ověření instalace používej tuto doménu a stávající Apache/PHP/MySQL.
Nespouštěj kvůli tomu vlastní Apache, MySQL, paralelní stack ani náhradní
`php -S`. Při problému nejprve ověř Laragon, vhost, porty a logy.

MySQL testy používají existující službu a vlastní dočasné databáze. Konkrétní
izolované testy mohou přes své stávající runnery vytvořit dočasný HTTP worker,
pokud potřebují oddělený router, zdroje nebo scénář přerušení. To není důvod
zakládat další serverový stack pro ověření běžné instalace.

Testovací doména neznamená prázdnou databázi. Bez zadání reinstalace nemaž
její data, konfiguraci ani účty a nespouštěj na ní destruktivní fresh-install
či rollback scénáře. Postup a ověřené zapojení: [lokální Laragon](docs/development/local-environment.md).

## Ověření

Nezávislé cílené kontroly lze spouštět souběžně, lokálně nejvýše čtyři
procesy najednou včetně jejich vnořených workerů. Před spuštěním ověř izolaci
databází, cache, pracovních adresářů, reportů a portů. Například čisté čtecí
kontroly stylu a hranic mohou běžet současně; build a kontrola jeho výstupu
musí běžet postupně. Při nejasné izolaci použij postupné spuštění.
Nespouštěj souběžně více úplných preflightů ani testy měnící stejné generované
assety, balíčky nebo živou instalaci. Existující runnery zůstávají kanonickým
vstupem. Hlavní PHP runner používá výslovně prověřené procesní rezervace
v `tests/support/parallel-groups.php`; neprověřené skupiny běží výhradně.
Výchozí `--jobs=3` se dále omezuje podle rodičů a vnořených workerů do čtyř
procesů, `--jobs=1` zachovává postupný běh. Nezávislé skupiny mohou měnit
pořadí startu; vnitřní scénáře skupin a rozsah závěrečných kontrol se nemění.
Při změně fixture, spawnování workeru či sdíleného zápisu znovu prověř její
procesní rezervaci; bez doložené izolace skupinu ze souběžného seznamu vyřaď.

Vol odpovídající kontroly podle změny. Hlavní úplná kontrola je `composer preflight`
po instalaci dev závislostí; nevytvářej alternativní univerzální runner.

Během ucelené etapy používej cílené kontroly; úplný měřený preflight patří
na její konec, pokud jej vyžaduje rozsah změny podle pravidel níže.
Výchozí dokončení běžné vývojové změny je úspěšné cílené ověření. Nespouštěj
`composer preflight`, `composer test` ani celou frontendovou sadu automaticky
po editaci, před odpovědí, kvůli čistému svědomí nebo jen proto, že změna leží
v `App/Core/`. Ani několik dotčených souborů či testovacích skupin samo o sobě
neznamená změnu společného runtime.
Současné runnery zaznamenávají časy, výsledky, přeskoky a rozsah
do `.work/tests/runs/`. Počet assertions není měřítkem pokrytí ani důvodem
pro přidání další úplné integrační kopie stejného scénáře.

### Rozsah ověření podle dopadu

Rozhoduje dopad na chování a počet konzumentů, nikoli počet změněných řádků
nebo přípona souboru. Sdílený konzument rozšiřuje kontrolu příslušného chování;
například společné CSS vyžaduje reprezentativní UI ověření, nikoli automaticky
databázové, instalační a rollback scénáře. Nejistotu o dopadu nejprve řeš
prohlédnutím volajících a kontraktů, ne spuštěním nejširší sady.

| Rozsah změny | Potřebné ověření | Úplný preflight |
| --- | --- | --- |
| Pouze dokumentace | Diff, odkazy a věcná správnost. | Ne. |
| Lokální vizuální úprava: barva, mezera, typografie nebo rozměr bez změny interakce | Diff, vizuální kontrola dotčené stránky na mobilu a desktopu; při změně CSS/assetů také UI kontrakty a asset report. | Ne; lze dokončit po cíleném ověření. |
| Sdílené CSS, responzivní layout nebo prezentační šablona | UI kontrakty, asset report, reprezentativní stránky dotčených konzumentů a příslušné frontendové scénáře; u PHP šablon také lint a render-only kontrola. Plošný refaktor prezentace rozšiřuje prezentační a frontendové ověření. | Ne pouze kvůli sdílené prezentaci. |
| Interakce UI: dialog, popover, filtr, navigace, fokus nebo lifecycle formuláře | Předchozí relevantní kontroly a cílené funkční/nativní regrese podle závazných kontraktů. Změna společného UI mechanismu rozšiřuje související frontendové scénáře. | Ne pouze kvůli sdílenému UI mechanismu. |
| Izolovaná změna aplikační logiky nebo oprava chyby | Levné kontroly a cílené doménové či HTTP testy včetně regrese opravené chyby. | Ne automaticky, pokud je dopad prokazatelně omezený. |
| Úprava testů, fixture, seznamu skupin nebo odstranění duplicitních/historických scénářů bez změny produkčního chování | Syntaxe a dotčené skupiny i skuteční konzumenti změněných fixture. Změna seznamu navíc vyžaduje kontrolu ID, cest a zachovaného pokrytí. | Ne; ani když jsou testy ve více doménách. |
| Změna core, bezpečnostního mechanismu, schématu, instalace/updateru nebo mechanismu assetů s určitelnými konzumenty | Příslušné kontrakty a cílené integrační regrese všech ovlivněných konzumentů; podle dopadu také update, přerušení a rollback. | Ne automaticky; kritičnost oblasti není důvod spouštět nesouvisející sady. |
| Plošná změna sestavy nebo souběh provázaných změn, jejichž integrační dopad nelze po prohlédnutí kontraktů a volajících pokrýt vymezenou sadou | Průběžně cílené kontroly; jednou na konci ucelené etapy úplné ověření. Uveď konkrétní vazby, kvůli kterým cílený rozsah nestačí. | Ano, výjimečně pro tento doložený rozsah. |
| Release | Zdrojové kontroly finálního commitu podle skutečného dopadu od poslední ověřené verze a samostatné ověření konkrétních vydávaných artefaktů podle release postupu. | Samotné vydání jej nevyžaduje. Platí stejný výběr podle dopadu jako během vývoje; plný průchod pouze při předchozím plošném rozsahu. |

Před testováním stručně uveď zvolený rozsah a důvod. Rozšiř ho, pokud se ukáže
další konzument, změna chování nebo nejasná hranice dopadu; samotná délka
testovací sady není důvod povinnou kontrolu vynechat. Pro lokální opravu
nepřidávej nový univerzální testovací profil ani test kopírující hodnoty CSS.
Před úplným preflightem pojmenuj konkrétní změněný kontrakt a důvod, proč
cílené kontroly nestačí, nebo uveď výslovný požadavek uživatele.
Bez takového důvodu dokonči práci po cíleném ověření. Ani oprava autentizace,
migrace, updateru nebo samotný release nevyžaduje nesouvisející sady;
vyžaduje důkladné regrese dotčeného chování podle tabulky výše.

Vizuální kontrolu prováděj na `https://tinycat.test/` po synchronizaci pouze
dotčených runtime souborů podle pravidel lokálního prostředí. U sdílené
komponenty zkontroluj skutečně dotčené veřejné/administrační či modulové
povrchy a relevantní stavy (například dlouhý text, prázdný seznam, otevřený
dialog). Změna geometrie, overflow nebo `z-index` vyžaduje kontrolu interakce,
pokud ovlivňuje ovladatelnost, překrytí nebo fokus. Pokud vizuální či nativní
ověření nebylo dostupné, výslovně to uveď; průchod statické kontroly je nenahrazuje.

### Postup testování během práce

- Před spuštěním vyber kontroly podle změněného chování a jeho volajících,
  ne pouze podle adresáře. Zkontroluj poslední reporty a rozlišuj výsledky
  pro současné zdroje od starších běhů. Úspěšný test neopakuj bez relevantní
  změny zdrojů, fixture, prostředí nebo nového podezření na regresi.
- Po úspěchu zvolených kontrol je ověření běžné změny dokončené. Další
  kontrolu přidej pouze kvůli konkrétnímu novému zjištění nebo závaznému
  kontraktu; samotná existence dalšího testu či blížící se konec odpovědi
  není důvod rozšiřovat běh.
- Nejprve spusť levné dotčené kontroly: syntaxi, styl, statickou analýzu,
  hranice, čistotu šablon a překlady podle povahy změny. Například nový účetní
  přehled ověř i přes `tests/quality/render-only-partials.php` ještě před
  browserovou sadou. Potom spusť cílené doménové, HTTP a nativní UI scénáře.
- Používej existující výběr `php tests/run.php --only=ID1,ID2` a
  `php tests/frontend/run.php --only=scenario.cjs`; ID zjistíš přes `--list`.
  Při úpravě jednoho scénáře nespouštěj automaticky celou frontendovou sadu.
  Povinné regrese z kontraktů tím nejsou zúžené.
- Ucelenou etapu určuje dokončené chování nebo refaktor, nikoli každá odpověď
  v chatu či přesun třídy. Pokud jej vyžaduje rozsah změny, úplný preflight
  spusť až po dokončení implementace,
  fixture, dokumentace a cílených kontrol. Nespouštěj před ním `composer test`
  ani celou frontendovou sadu jen pro jistotu; preflight je obsahuje.
- Během závěrečného preflightu neměň jeho zdroje, fixture ani generované vstupy
  a nespouštěj nad nimi jiné zapisující operace, ani v jiném vlákně.
  Potřebnou opravu nejprve odděl od běhu: nech ho dokončit bez editací,
  nebo řízeně ukonči pouze příslušný runner a jeho workers. Potom opravuj.
- Po selhání přečti konkrétní log, oprav příčinu a nejprve zopakuj selhanou
  skupinu a související levné kontroly. Znovu nespouštěj celý preflight jako
  prostředek ladění. Je-li úplný preflight vyžadovaný, po dokončení oprav
  proveď závěrečný úplný běh nad
  stabilními zdroji; cílem je jeden platný finální průchod, ne zákaz opakování
  po skutečné opravě. `source_changes_during_run` musí být prázdné, jinak běh
  nevydávej za úplné ověření finálního stavu.
- Změní-li dokumentace také spustitelné vstupy nebo kontrakt chování,
  ověř příslušnou implementaci.
- Při releasu rozlišuj zdrojový preflight od ověření konkrétního podepsaného
  artefaktu. ZIP, podpis, podporovaný update a rollback nenahrazuje zelené CI.
  Již úspěšné CI stejného commitu lze využít pro stejný rozsah a prostředí;
  další běh kvůli tagu sám o sobě nepřidává pokrytí, pokud se nemění vstupy.
  Vyžadované release kontroly a pravidla publikace zachovej.
- Při změně modulových kontraktů ověř skutečný publikovaný pár core/modul,
  nejen fixture se současným PHP a testovacími čísly verzí. Stávající rollback
  obnovuje pouze poslední operaci, nikoli zásobník starších záloh. Dílčí obnovy
  testuj samostatně bez přepisování journalu; pro návrat celé vícekrokové
  aktualizace musí existovat ověřená úplná záloha aplikace a databáze.
- Aktivní modul při rehearsal nevypínej jen proto, aby prošel update. Ověř
  skutečně nabízenou cestu s původními třídami updateru včetně asset workeru.
  Oprava v novém souboru nenahradí již načtenou starou PHP třídu; nutný bridge
  vynuť minimální verzí podepsaného následného balíčku před první změnou souborů.
- U živého webu ověř zachování původních řádků k hranici zálohy a rozlišuj
  nově přibývající provozní historii plánovače. Aktivační stav kontroluj
  strukturovaně: verze v `storage/deployment.json` se aktualizací záměrně mění;
  konfigurace a uživatelské soubory vyžadují samostatné ověření neměnnosti.
- Malý hotfix se nestává plošnou změnou pouhým zvýšením verze. Projdi celý
  diff od poslední ověřené verze, zaznamenej dopad a vyber regrese příslušných
  konzumentů. `composer preflight -- --tests=ID1,ID2` spojuje všechny levné
  zdrojové kontroly s vybranými PHP skupinami; výsledek je cílené ověření,
  nikoli plný preflight. Stejný výběr umožňuje ruční quality CI. Ověření
  skutečných podepsaných artefaktů, podporovaného update a rollbacku zůstává
  povinné; nezaměňuj je za testování syntetických balíčků ve zdrojové sadě.
- Ve výsledku uveď rozsah, výsledek a cestu reportu, případné přeskoky
  a neprovedené kontroly. Časy rodiče a potomků nesčítej. Odhad úspory
  odděl od měření a počet assertions nepoužívej jako důkaz účinnosti testů.

| Změna | Relevantní kontroly |
| --- | --- |
| PHP a doménová logika | `php tools/quality/php-lint.php`, `composer style`, `composer analyse` a příslušné testy v `tests/`. |
| API a oprávnění | `php tests/http/api-contract.php` a doménové scénáře. |
| Hranice a šablony | `php tests/quality/module-boundaries.php`, `php tests/quality/dependencies.php`, `php tests/quality/render-only-partials.php`. |
| UI a assety | `php tests/quality/ui-contracts.php`, příslušné frontendové testy a `php tools/assets/asset-report.php --check`. |
| Překlady | `php tools/quality/check-translations.php` a testy katalogů v `tests/presentation/`. |
| Release a updater | Testy balíčků v `tests/release/` a `php tests/release/updater/run.php`. |

Zachovej build kontroly `tools/quality/modal-contracts.php` a `tools/quality/ui-contracts.php`.
Při změnách dialogů, popoverů a filtrů spusť také nativní regresní testy uvedené
v jejich závazných kontraktech; neobcházej je lokální implementací.
Browser testy používají `TINYCAT_TEST_PLAYWRIGHT_MODULE`; instalaci ukazuje
`.github/workflows/quality.yml`. U ověření uveď, co prošlo a co nebylo spuštěno
nebo vyžadovalo nedostupné prostředí.

## Dokumentace a nástroje

Dokumenty zařazuj podle účelu a aktualizuj [rozcestník](docs/README.md).
Návrhy v `docs/plans/` nejsou popisem implementovaného stavu;
historické audity zachycují stav k uvedenému datu.

Při přesunech aktualizuj společně odkazy a volající, včetně Composeru, CI,
relativních importů a kopírování nástrojů do testovacích fixture. UI inventář
obnovuj přes `python tools/assets/ui-inventory.py`.
Nové nástroje zařaď podle účelu a zdokumentuj jejich vstup. Samotné
stáří ani chybějící interní volající neprokazují nepotřebnost CLI příkazu.

Vývojové výstupy ukládej do `.work/` přes `tools/support/workspace.php`,
nikoli do runtime `storage/`. Zachovej zdejší klíče, zálohy a stav rozpracovaných
importů podle [pravidel storage](docs/development/storage.md).

## Learnings

Při odstraňování konvenčně objevovaných zdrojů modulu (například
`assets/component-extensions.json`) ověř i výměnu skutečného starého balíčku.
Modulový lifecycle musí vyřazené soubory nejprve zálohovat a odstranit před
callbackem, který může sestavovat assety; pozdější mazání ponechá neplatnou
kombinaci nového katalogu se starými rozšířeními. Ověř také přesnou obnovu
vyřazeného souboru při rollbacku.
Fixture dalších modulových upgradů odvozuj od verze převzaté při oddělení core;
pevné číslo může po zvýšení podporovaného minima nechtěně testovat downgrade.
