# Core a funkční moduly

Core je povinný framework. Funkční modul přidává konkrétní použití aplikace
a lze jej vypnout. Social je volitelný; čisté core nepotřebuje jeho data ani UI.
Administrace a správa modulů zůstávají součástí core.

Společné veřejné vstupy a jejich vynucení určuje
[kontrakt core pro API, UI a validace](../contracts/core-application-contract.md).

Začínáš nový modul? Použij [vstupní manuál s příklady](module-authoring.md).

```text
modules/
  catalog.json                  # Podepsaný katalog publikovaných ZIPů
  catalog.sig
  Social/                       # Kanonické verzované zdroje Socialu
App/
  Console.php
  modules.php                    # Výchozí výběr Socialu
  Core/
    services.json                # Povinné registrace frameworku, ne modulové manifesty
    Runtime/                     # HTTP/CLI start a načtení frameworku
    Modules/                     # Kontrakty, katalog, zdroje, lifecycle a deployment
    Http/
    Database/
    Identity/                    # Účty, oprávnění, API i přihlášení
    Security/
    Settings/
    Text/                        # Lexikální práce s textem a URL
    Links/                       # Obecná metadata a mechanismy odkazů
    Files/                       # Souborové mechanismy a reference vlastníků
    Feeds/                       # Parser RSS, Atom a JSON Feed
    Tasks/                       # Běh, plánování, API, administrace a historie úloh
      Health/                    # Diagnostické sondy a upozornění
    Mail/
    Notifications/
    Discovery/
    Updates/
    Installation/
    Ui/
      Admin/                     # Společný rám administrace a navigace
      templates/
    Support/
  Modules/                       # Instalace; v checkoutu ignorovaná vývojová kopie
    Social/
      module.json                # Jediná aktivace celého Socialu
      src/
        Module.php               # Jediný registrační a inicializační bod
        Profiles/
        Posts/                   # Příspěvek, feed, tagy, odkazy a přílohy
        Discussion/              # Komentáře a reakce
        Moderation/
        Search/
        Bots/                    # Botí účty, zdroje a publikační fronty
        Site/                    # Veřejné stránky a příspěvky UI
      migrations/
      templates/
      lang/
      emails/
      assets/
```

## Orientace v návodech

- [Manuál autora](module-authoring.md) vede od manifestu k funkčnímu modulu.
- [Doménová data](domain-storage.md) vysvětlují vlastnictví schématu a archivaci migrací.
- [HTTP transport](modules.md) popisuje resources, dokumenty a příspěvky UI.
- [Sdílené vykreslování](partials.md) popisuje komponenty a doručování assetů.
- [Storage](storage.md) určuje souborové mechanismy a životnost pracovních výstupů.
- [Lokální prostředí](local-environment.md) popisuje synchronizaci a ověření na Laragonu.

Social má jeden manifest a jediný registrační vstup `src/Module.php`.
Profily, příspěvky, diskuse, moderace, hledání a importy jsou jeho vnitřní části,
nikoli samostatně aktivovatelné moduly. Pevné vazby uvnitř vlastníka mohou být
přímá volání; typované lazy příspěvky jsou určeny pro rozšíření core.

## Načtení a vlastnictví

`Resources` drží aktuální katalog i jeho lazy `Registries`. Změna katalogu nebo
vstup do vnořeného `withCatalog()` zneplatní registry stejnou revizí; opuštění
scope obnoví původní výběr. Další globální vazba loaderu na registry není potřeba.
Povinná UI platforma poskytuje příspěvky běžným kontraktem `ProvidesContributions`;
její inicializace zůstává explicitní součástí startu frameworku.

Inventář metadat se v jednom čtecím průchodu předává mezi výběrem, kontrolou
dostupnosti a administrací. Nejde o trvalou cache: mutace znovu ověřují skutečné
zdroje pod společným deployment zámkem. Balíčky, aktivace i oddělení core používají
stejný workspace a staging s náhodným 32znakovým hexadecimálním názvem. Úklid
rozpozná také opuštěné starší stagingy aktivace a oddělení; cizí adresáře nemaže.

HTTP vstup načítá přímo `Core/Runtime/autoload.php`, explicitně volá
`Application::start()` a předává požadavek `HttpKernel::respond()`. Samostatná
bootstrapová obálka není potřeba. Stejný loader používají produkční CLI vstupy;
kontrola minimální verze PHP probíhá před autoloadováním tříd.

Externí skripty a nástroje načítají `App/Core/Runtime/autoload.php` pomocí
`require_once`; loader nezahajuje aplikaci, SQL ani session. Nástroj, který
potřebuje celý runtime, pak explicitně volá `Application::start()`.
Obálka `App/autoload.php` je odstraněná. Před aktualizací z dokončené 6.0.10
obnov privátní rescue launcher příkazem `php App/Console.php rescue` podle
[aktualizačního návodu](../operations/updates.md#retiring-the-autoload-facade).

`Core/Runtime/Framework` nejprve načte čistá metadata povinných služeb
z `Core/services.json`. `Core/Modules/Loader` k nim přidá explicitně vybrané
aktivované funkční manifesty, ověří namespace a závislosti a vytvoří společný katalog.
Dostupnost určuje metadata-only inventář `App/Modules/*/module.json`; neaktivní
modul se při inventarizaci nenačítá jako PHP. Výchozí aktivace zdrojů například:

```php
return [
    'tinycat.social' => 'App/Modules/Social/module.json',
];
```

Prázdný výběr znamená celý framework bez funkčních modulů. Služby core
se neuvádějí do tohoto seznamu ani do `storage/deployment.json`. Stabilní
interní capability ID označují povinné služby frameworku. Historické migrační
streamy jako `tinycat.publishing` nejsou capability ani aktivovatelné moduly.

`Core/Modules/Resources` poskytuje stejný katalog bootstrapu, překladům,
komponentám, assetům i buildu. Soukromé zdroje patří svému vlastníkovi.
Core má vlastní překlady a UI; Social má společný katalog svých částí.
Pouhá přítomnost adresáře modul neaktivuje. Neaktivní zdroje nesmějí proniknout
do klientského grafu ani přes nepřímý import.

Manifest deklaruje poskytovatele `services`, `routes`, `schema` a
`contributions`. `src/Module.php` může implementovat všechny odpovídající
kontrakty. Metadata a příspěvky neprovádějí SQL, session ani provozní operace;
callbacky se vyhodnocují až při použití. Instalace a migrace jsou explicitní
lifecycle operace. API vrací data, Pages autorizuje a připravuje vstupy,
šablony pouze vykreslují.

## Hranice domén

Core/Identity vlastní účty a jejich administraci. Social/Profiles vlastní
veřejné autory a vztahy. Životní cyklus účtu používá příspěvky vlastníků;
při smazání zapojuje i nainstalované neaktivní vlastníky zachovaných dat.

Social vlastní celý status v `social_posts` a vlastní diskuse, reakce, tagy,
odkazy, média a zdroje. Core neobsahuje
univerzální publikační tabulky. Podrobný [inventář a mechanismy](domain-storage.md)
rozlišují technickou podporu od doménového SQL. Souběh ani stejné ID nevytváří
vazbu mezi vlastníky.

Core poskytuje společný dokument, formulářové prvky, seznamy a dialogy. Moduly přispívají
stránkami, homepage a dashboardy. `/` a `/admin` vybírá core z aktivních
definic; vypnutí jednoho modulu neodstraní účet ani data druhého.

Veřejné stránky Socialu posílají společný komponentový obsah do `Core/Ui/Page`.
Ten vybere [samostatné téma](themes.md), nebo použije core rám. Administraci
obsluhuje core před výběrem veřejného tématu. Botí seznamy používají společné
`Admin/Definitions::page()` a dodávají jen vlastní akce, například předání ID bota
do formuláře nového zdroje. Stejný rám se neskládá podruhé v modulu.

## Migrace a kompatibilita

Podepsaný descriptor odděluje `selection` funkčních modulů od povinného
`framework`. `schemaOwners` přiřazuje historické streamy aktuálním vlastníkům;
historické ID není aktivační jednotka. Každý vlastník deklaruje vlastní
historii a aktuální fresh baseline. Publikované bajty, checksumy a journalové
záznamy se nemění. Archivní prefix a podporované schéma vlastníka popisují
[doménová data](domain-storage.md#archivace-migrační-historie).

Runtime vyžaduje dokončenou 9.0.5 bez tabulky `module_installations`.
Samotné číslo verze nedokládá dokončený přechod. Starší a nedokončené instalace
řeš podle [provozního návodu](../operations/updates.md#supported-update-baseline),
nikoli obnovením historických adaptérů. Nainstalovaný vypnutý vlastník zachovává
data i svůj aktivační stav; neznámý modul nelze aktualizací zahodit či přejmenovat.

Popisky tabulek pro instalátor a klientskou prezentaci vlastních nastavení
dodává vlastník ve svých překladech a assetech. Core vybírá tabulky z registrací;
instalační text nepředpokládá přítomnost konkrétního funkčního modulu.

Core nemá publikační renderer ani registr publikačních textových politik.
`Social/Posts/TextResource` a `PostCreation` vlastní zpracování
sociálního textu včetně kontextu příspěvku a komentáře. Core poskytuje pouze
lexikální mechanismy; aktivní Social nemění text jiného vlastníka.

Postup instalace, aktivace a aktualizace popisuje
[provozní návod](../operations/module-deployment.md). Závazné transportní
a UI kontrakty zůstávají v [modulech a transportu](modules.md).

## Rozšíření identity a společné služby

`Core/Identity/Integration` poskytuje lazy body `register`, `recovery`, `landing`,
`profile` a `next`. Mail dodává doručení obnovy, funkční modul může připojit
navigaci účtu. Registrace těchto callbacků neprovádí SQL. Ochranu primárního
administrátora vlastní Identity: seznam použije explicitní snapshot ID,
zápis aktuální zamykací čtení.

`Core/Ui/Platform` registruje `HttpPolicy` pod `tinycat.core`; tok požadavku
řídí `Core/Runtime/HttpKernel`. Externí originy přehrávačů dodává vlastník
lazy přes `PlayerOrigins` v `Contributions`, core validuje a skládá CSP.
Bez přispívajícího modulu core externí přehrávače nepovoluje.

Vykreslování, escapování a důvěryhodný `Markup` vlastní `Core/Ui`;
[použití komponent](partials.md) nesmí propouštět prezentační hodnoty do API.
`Core/Text/Text` poskytuje lexikální operace, `Support/Values` normalizaci ID.
Katalogy časových nastavení vlastní `Settings/Sections`, převody `Support/Dates`.
Diagnostiku a reset OPcache vlastní `Runtime/Debug`; provozní použití popisuje
[debugging](../operations/debugging.md). Identitu sestavy a úklid assetů popisuje
[storage](storage.md#generated-assets).

## Sestaven? sch?mat a instalace bal??k?

Distribu?n? v?b?r pou??v? pouze cesty k manifest?m; PHP n?zev t??dy nen?
alternativn? registrace. `Providers::schemaPlan()` spole?n? ov??uje sch?mata
a jejich vlastn?ky. ?sp??n? v?sledek se sd?l? pouze uvnit? startup scope
a p?i stejn? revizi v?b?ru; samostatn? operace znovu ov??uje aktu?ln? zdroje.
Historick? registrace streamu `tinycat.support` z?st?v? zachovan? tak? pro
updater s p?vodn? t??dou sch?matu ji? na?tenou v pam?ti.

Instalace z podepsan?ho katalogu p?ed? ov??enou identitu vyd?n? p??mo
instal?toru bal??ku. ZIP se p?iprav? jednou a jeho identita se porovn? p?ed
zm?nou instalace. Kontrola revize pod deployment z?mkem z?st?v? povinn?.
