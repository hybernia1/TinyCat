# Core a funkční moduly

Core je povinný framework. Funkční modul přidává konkrétní použití aplikace
a lze jej vypnout. Social je volitelný; čisté core nepotřebuje jeho data ani UI.
Administrace a správa modulů zůstávají součástí core.

Společné veřejné vstupy a jejich vynucení určuje
[kontrakt core pro API, UI a validace](../contracts/core-application-contract.md).

Začínáš nový modul? Použij [vstupní manuál s příklady](module-authoring.md).

Výsledek přestavby, kompatibilitu a měřené ověření zachycuje
[zápis etapy z 12. 11. 2026](../audits/framework-and-social-rebuild-2026-11-12.md).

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
    Text/                        # Čistá příprava a prezentace textu
    Links/                       # Parsery, metadata a prezentace odkazů
    Files/                       # Souborové mechanismy a reference vlastníků
    Feeds/                       # Parser a technický průchod importem
    Tasks/                       # Úlohy: běh, plánování, API, administrace a historie
    Mail/
    Notifications/
    Discovery/
    Health/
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

Vrstva `Composition` ani produktové bootstrapy neexistují. Vnitřní složky
Socialu nemají manifesty, aktivační stav ani samostatné položky ve správci.
Jejich pomocné registrace volá výhradně `Social/Module.php`.

Uvnitř Socialu profily volají přímo jeho autorské stránky, statistiky a
notifikační události. Příspěvky používají přímo vlastní notifikační služby;
tyto pevné vazby nepotřebují další callbackový registr. Lazy příspěvky do core
a veřejné kontrakty mezi modulem a frameworkem zůstávají zachované.

`Social/Posts/PostCreation` je jediná příprava a vytvoření sociálního příspěvku,
společná pro ruční zápis i feed import. `Social/Posts/Tags` vlastní normalizaci,
vazby tagů a jejich veřejné výpisy bez dědičné mezivrstvy. `Posts/Resource`
předává vlastní odkazy přímo vlastnímu `Social/Posts/TextResource`.
Transakční aktualizaci a mazání uložených dat poskytuje `Posts/Repository`.
Diskuse a reakce volají přímo `Posts/InteractionPolicy`; vlastní interní registr
vlastníků nemají. Nastavení a lokalizaci URL čtou z core a blokování odkazů
z vlastní `Posts/Policy`. Sociální text připravuje přímo `Posts/PostCreation`, importní redakční čištění vlastní Bots.

Účtové akce, uživatelská jména a avatary se volají přímo přes `Core/Identity`.
Social nemá přeposílací třídy `Profiles/Actions`, `Profiles/Usernames`,
`Profiles/Avatar`, `Profiles/Avatars` ani `Profiles/Accounts`. `Profiles/Roles` vlastní pouze sociální
vlastnosti rolí; přihlašování a správa účtů používají `Core/Identity/Roles`.
Klientský Social přispívá do core navigace načtením a vykreslením stránky;
historii, scroll a řízení souběžných přechodů vlastní společný mechanismus.

`Social/Module` je jediný poskytovatel modulových kontraktů. Registrace profilů,
příspěvků, botů, moderace, hledání a webu vlastní jeho pojmenované privátní
metody; doménové `Api` zůstávají oddělené. Šest sad příspěvků skládá přes
`Registries`, které ověřují duplicity a pořadí.
Jediným zdrojem inventáře tabulek jsou příslušná `Schema`;
hlavní modul z nich skládá úplný seznam. Aktivační stav účtu mění
`Core/Identity/Administration`, Social připojuje lazy callback pro své botí zdroje.
Reference souborů poskytuje přímo `Module::fileReferences()` i pro instalovaný
vypnutý Social; SQL běží až při volání. `Posts/ContentLinks` vlastní sociální UTM
politiku a předává ověřený obsah společnému resolveru. `Bots/FeedPublication`
poskytuje samostatně volatelné `defaultSourceTemplate()`, `renderPost()`,
`prepareImage()`, `prepare()` a `attachments()`; příprava nepublikuje ani nemění
plánování či GUID. `Importer` vlastní běh zdrojů a tyto metody nepřeposílá.
Historické migrační streamy, baseline soubory a checksumy se tím nemění.

Profily neposkytují účtové stránky, administrativní view data ani obálku
administrativní navigace. Veřejné autorské stránky registruje `PublicPages`
přímo přes `Posts/AuthorPages`. `Profiles/Profiles::resource()` doplňuje k identitě
sociální URL; sledovaní autoři používají přímo společné komponenty. Sledování i jeho
odstranění patří do `Profiles/Following`.

Klientské účty používají `TinyCat.accounts`, sociální vztahy
`TinyCat.socialUsers`. Sdílený objekt ani alias `TinyCat.users` neexistuje.
Editor, přehrávače a překlady používají přímo `TinyCat.publishing.controllers`;
Social k nim nekopíruje druhé ovladače. Mobilní sociální URL vlastní jeho
samostatná navigační politika. `Site/Sidebar` připravuje totožná data
pro počáteční HTML i deferred resource.

Výchozí jazyk dokumentů zajišťuje `Localization::defaultLocale()` nezávisle na
jazyku návštěvníka. Technické oEmbed URL ověřuje core; Social poskytuje data
viditelného statusu. Strojové chyby dokumentů používají `Http/Document`, API dál
společnou API obálku. HTTP CSP čerpá podporované přehrávače přímo z core katalogu,
Moduly neudržují globální kopii povolených originů. Inicializace Socialu
neresetuje URL konfiguraci ani vlastnictví textových politik jiných poskytovatelů.

## Načtení a vlastnictví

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

Core poskytuje společný dokument, editor, seznamy a dialogy. Moduly přispívají
stránkami, homepage a dashboardy. `/` a `/admin` vybírá core z aktivních
definic; vypnutí jednoho modulu neodstraní účet ani data druhého.

Veřejné stránky Socialu posílají společný komponentový obsah do `Core/Ui/Page`.
Ten vybere [samostatné téma](themes.md), nebo použije core rám. Administraci
obsluhuje core před výběrem veřejného tématu. Botí seznamy používají společné
`Admin/Definitions::page()` a dodávají jen vlastní akce, například předání ID bota
do formuláře nového zdroje. Stejný rám se neskládá podruhé v modulu.

## Migrace a kompatibilita

Podepsaný descriptor odděluje `selection` od povinného `framework`
bez Publishingu. `schemaOwners` přiřazuje historické streamy aktuálním vlastníkům.
Social vlastní Users, Moderation, Bots, Publishing verze 4 a Status verze 3;
Historické ID není aktivační jednotka. Publikované migrační
bajty a checksumy se nemění. Vestavěná historie je od 6.0.9 archivní prefix
formátu 4 s původními ID, pořadím, checksumy a explicitním `file: null`.
Každý vlastník má samostatnou podepsanou `fresh` baseline bez řetězení starých
datových převodů. Původní journalové záznamy se nepřepisují.
Aktualizační cesta a retirement historie jsou v [datovém kontraktu](domain-storage.md).

Současné vývojové zdroje podporují descriptor formátu 3 i 4 a vyžadují
dokončenou 9.0.5 bez tabulky `module_installations`. Starší instalace nejprve
projdou neměnným podepsaným řetězcem až na 9.0.5 podle
[aktuálního provozního návodu](../operations/updates.md#supported-update-baseline).
Archivovaný prefix vyžaduje také odpovídající dokončené
schéma vlastníka. Starší aktivační ID převádí nezměněný podepsaný release
6.0.6, archivní čtení přidává neměnná 6.0.8; současný core nemá seznam částí
Socialu ani převodní adaptér. Povinné
technické schopnosti deklaruje `Core/Runtime/Framework::CAPABILITIES`.
Nainstalovaný vypnutý vlastník zůstane vypnutý a zachová vlastnictví dat.
Neznámý nainstalovaný modul nelze přechodem zahodit ani přejmenovat.

Popisky tabulek pro instalátor a klientskou prezentaci vlastních nastavení
dodává vlastník ve svých překladech a assetech. Core vybírá tabulky z registrací;
instalační text nepředpokládá přítomnost konkrétního funkčního modulu.

Core nemá publikační renderer ani registr publikačních textových politik.
`Social/Posts/InlinePresentation`, `TextResource` a `PostCreation` vlastní zpracování
sociálního textu včetně kontextu příspěvku a komentáře. Core poskytuje pouze
lexikální mechanismy; aktivní Social nemění text jiného vlastníka.

Postup instalace, aktivace a aktualizace popisuje
[provozní návod](../operations/module-deployment.md). Závazné transportní
a UI kontrakty zůstávají v [modulech a transportu](modules.md).

Identity exposes five lazy extension points through `Core/Identity/Integration`: `register`,
`recovery` (Mail delivery), and `landing`, `profile`, `next` (optional module navigation).
Registration availability uses the core setting; URL localization, metadata, page rendering
and HTTP errors use their canonical core services directly. Authentication applies account
and browser locale before locale routing; the Identity service provider owns the lazy
readiness probe. Neither runs SQL during metadata registration. Administration owns primary
admin protection, with a single explicit primary-ID snapshot per listing and fresh locking
reads during account writes. No process-static primary-ID cache is retained.

Shared view rendering, declarative PHP/browser components, HTML escaping and the
explicit trusted `Markup` value belong to `Core/Ui`. Ordinary strings remain
escaped; only server-composed `Markup` can enter trusted component slots, and
API resources reject this presentation value. Lexical text mechanisms live in
`Core/Text/Text`; ordered positive ID normalization is `Support/Values`.
Settings owns its date/time/timezone option catalogs in `Settings/Sections`;
`Support/Dates` retains conversions and its independent option resolver.
`Modules/DeploymentIdentity` owns module/package selection identity;
`Updates/Cleanup` retires backups and generated release files using shared updater
admission, one cleanup lock and one verified rollback selection. The existing
`update_files` maintenance contribution handles both in one bounded pass;
`retired_build_files` remains readable only in historical task results.
OPCache diagnostics and resets live in `Runtime/Debug`,
while data cache diagnostics retain their private Memcached client.
