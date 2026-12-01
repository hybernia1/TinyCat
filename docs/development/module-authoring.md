# Jak vytvořit modul TinyCat

V tomto repozitáři vytvářej zdroje do `modules/<Name>/` (například
`modules/Social/`). Příklady `App/Modules/<Name>/` níže označují instalační a
runtime podobu modulu. `php tools/modules/prepare.php` ji připraví jako
ignorovanou vývojovou kopii pro stávající nástroje; upravuj zdroje v `modules/`.
Builder přijímá přímo `--module=modules/<Name>`. Instalační ZIP a runtime se
nadále řídí cestami `App/Modules/<Name>/`, včetně assetových cest manifestů.

Vstupní manuál pro autora funkčního modulu. Začni hranicí jeho odpovědnosti,
pak manifestem, registrací a stránkou. Další schopnosti přidávej podle potřeby.
Závazná pravidla shrnuje [kontrakt modulu](../contracts/module-contract.md).
Podrobnosti doplňují [architektura](core-and-modules.md),
[transport](modules.md) a [instalace a aktivace](../operations/module-deployment.md).
Audity a otevřené plány nejsou referencí aktuálního API.

Debug automaticky zajišťuje core podle konfigurace instalace. Modul neregistruje
vlastní handlery ani lokální debug přepínač. Nečekané výjimky nech projít na
společnou hranici; pokud po výjimce pokračuješ fallbackem, ohlas ji přes
`TinyCat\Core\Runtime\Failure::report($error)`. Očekávaná odmítnutí používají
společnou validaci nebo explicitní veřejnou HTTP chybu podle
[kontraktu chyb](../contracts/error-handling.md).

## Co poskytuje core a co vlastní modul

Společné chování a veřejné vstupy určuje [kontrakt core pro API, UI a validace](../contracts/core-application-contract.md).

Limity a povolené hodnoty pole deklaruj jednou v pravidlech vlastníka. Pro metadata
editoru použij `Validator::constraints($rules)` a pro server stejná pravidla;
výchozí hodnoty a přípravu vstupu vlastní modul. Připravený vstup validuj také
při ukládání mimo HTTP. Komponenty čerpají z `constraints`, nikoli z další kopie
čísel. Znakové limity mapuj na `data-max-length`/`data-min-length`, UTF-8 bajty
na `data-max-bytes`; společné formuláře zajišťují kontrolu a zachování konceptu.
Editor v asset manifestu deklaruje `uses: ["ui.form-constraints"]`.

Pro přechody mezi celými stránkami použij
`TinyCat.navigation.registerPage({ accepts, target, load, apply })`.
Ve svém klientském vstupu importuj `App/Core/Ui/assets/runtime/page-navigation.js`.
`load(url, signal)` načte vlastní data přes společný API klient a vrátí i
kanonické `url`; `apply(target, data)` vykreslí obsah. Historii, scroll,
rušení čtení a guard konceptů řeší core. Běžné seznamy dál používají společnou
navigaci seznamů. Podrobnosti jsou v kontraktu core uvedeném výše.

Formulář připoj ke společnému AJAX submitu; vlastní callback aktualizuje doménové
výsledky. Potvrzení náhledu nebo jinou podmínku připoj přes
`TinyCat.forms.setSubmitGuard(form, callback)`, nikoli dalším submit listenerem.
Veřejnou stránku s AJAX resource registruj přes `Router::page()` a klientovi
předej `Router::pageDefinitions()`; neduplikuj seznam cest v PHP a JavaScriptu.
Core je povinný framework. Modul vlastní konkrétní funkci od registrace přes
data a pravidla až po UI. Vypnutí odstraní runtime příspěvky, zachová data.

| Potřeba | Core poskytuje | Modul dodá |
| --- | --- | --- |
| Účty | Identity, přihlášení, správu a oprávnění | Doménové vazby a pravidla. |
| Doménová data | DB, transakce, parsery textu/odkazů a soubory | Vlastní entity, tabulky, FK, pravidla a repository. |
| Diskuse a reakce | Obecné formuláře, dialogy a komponenty | Vlastní editor, renderer, revize, tabulky, autorizovaný cíl, transakce a události. |
| Importy | FeedParser pro RSS, Atom a JSON Feed | Vlastní importní průchod, zdroje, historie a publikace. |
| Úlohy | Tasks, zámky, historii a rozhraní | ScheduledTask a pracovní callback. |
| Nastavení | Settings a společný editor | Vlastní klíče, sekce, validaci a překlady. |
| Oznámení a pošta | Notifications a Mail | Událost, příjemce, odkazy a vlastní šablony. |
| Hledání a sitemap | Discovery a skládání zdrojů | SQL, viditelnost a kanonické URL. |
| Prezentace | Rám, komponenty, AJAX, formuláře a dialogy | Stránky, pole, data a akce vlastní funkce. |

Modul nemusí používat všechny schopnosti. Veřejná stránka funguje bez Socialu.
Nevytvářej druhý HTTP klient, DB vrstvu, scheduler, překladač nebo modalový systém.
Závislost na jiném funkčním modulu musí být výslovná a skutečně potřebná.

Pro ASCII segment URL použij `TinyCat\Core\Text\Text::slug($text)`.
Převod používá ICU, případně iconv, a podporuje vlastní oddělovač.
Stabilní identitu, skládání URL a pravidla přesměrování vlastní modul.
Uložené identifikátory se při změnách konzumentů nepřepočítávají.

## Udržování migrační historie

Vlastník drží jedno aktuální samostatné fresh schéma a pouze delty od svého
nejstaršího podporovaného schématu. `ModuleSchema::migrations` zůstává jediným
zdrojem ID, pořadí a checksumů pro runtime i podepsaný descriptor. Krátké historie
zapisuj přehledně po záznamech; další metadata loader není potřeba.

Při nové změně přidej nový souvislý `SchemaMigration` s novým ID a executable
souborem a vytvoř odpovídající nové fresh schéma s aktuální verzí. Publikované
PHP soubory včetně fresh baseline ani jejich checksumy neupravuj. Nová baseline
nesmí vyžadovat historickou deltu; případné společné DDL zahrň do nového zdroje.
Starou baseline potřebnou pro regresi přesuň beze změny bajtů do
[`tests/fixtures/migrations`](../../tests/fixtures/migrations/README.md), aktualizuj
volající i explicitní kopírování do disposable source roots.

Při posunu podporovaného checkpointu pravidelně archivuj dokončený souvislý
prefix: zachovej ID, sequence a původní LF checksum, nastav pouze `file: null`.
`minimumVersion` se odvozuje z prefixu každého vlastníka; verze core ani existence
tabulek nenahrazuje dokončené schéma externího či vypnutého modulu. Ověř fresh,
upgrade z checkpointu, odmítnutí starší/neúplné/poškozené historie a snapshot
rollback. Journal se nemaže ani nepřepisuje. Archivace vyžaduje již vydaný
checkpoint-aware updater; aktuální distribuční format 4 a module format 2 jej
podporují.

Produktový builder i `PackageRegistry::capture` používají
`Distribution::migrationSources` nad týmž katalogem vlastníků. Z deklarované
`resources.migrations` složky distribuují pouze executable/fresh zdroje
odkazované descriptorem. Neodkazované historické PHP do balíčku nepatří.
Závislosti spustitelného schématu musí být samostatné runtime služby mimo tuto
resource složku, nebo součást jeho samostatného zdroje. Při release doplň skutečně
odstraněné runtime cesty do nové deletion položky; staré položky neměň.

## 1. Adresář a manifest

Začni `php tools/modules/module.php create Notes`. Vytvoří pouze manifest
a `src/Module.php`, bez aktivace a bez prázdných složek. ID `example.notes`
nahraď vlastním stabilním ID. `php tools/modules/module.php check Notes` nad
kanonickými zdroji připraví ignorovanou runtime kopii a ověří metadata,
providery, registry, routy a vazby assetů;
nespouští inicializaci, datové callbacky ani migrace. Načítá důvěryhodné PHP
deklarace modulu. Přípravu vývojové runtime kopie dál provádí `prepare.php`.

Následující `Notes` je minimální informační modul bez databáze. Je to ukázka,
nikoli předinstalovaný modul. ID, namespace, URL a komponenty mají vlastní prefix.

Provider rout musí v manifestu deklarovat stabilní `httpNamespace` (v příkladu
`notes`). Není odvozený z poslední části ID ani PHP namespace. Použij
`/admin/notes/...` a `/api/notes/...`; cizí nebo rezervované prefixy se odmítnou.
Před aktivací inventář ověří také kolizi s neaktivními zdroji. Podrobný
[HTTP kontrakt vlastníka](../contracts/module-contract.md#http-namespace-vlastníka)
popisuje úzké kompatibilní výjimky.

```text
App/Modules/Notes/
  module.json
  src/Module.php
  src/Pages.php
  assets/module.json
  assets/components.json
  lang/cs.json
  lang/en.json
  … další podporované jazyky
```

Podle potřeby přidej `templates/`, `migrations/`, `emails/`, JS a CSS.
Prázdné zdroje nemusíš deklarovat. `module.json`:

```json
{
  "format": 2,
  "coreApi": 3,
  "id": "tinycat.notes",
  "namespace": "TinyCat\\Notes\\",
  "httpNamespace": "notes",
  "requires": [],
  "providers": ["routes", "contributions"]
}
```

Cesty `resources` jsou relativní ke kořeni modulu, PHP třídy patří do `src/`.
Ve formátu 2 nemusíš `resources` uvádět: core vybere existující standardní zdroje
`lang/`, `emails/`, `templates/`, `migrations/` a tři katalogy v `assets/`:
`module.json`, `components.json`, `component-extensions.json`. Explicitní mapa
výchozí výběr nahrazuje; `{}` vybere žádné zdroje. Seznam providerů používá
jediný vstup `src/Module.php`. Staré manifesty a mapy providerových tříd
core odmítá; modul nemá druhý kompatibilní registrační zápis.
Deklaruj pouze skutečně používané frameworkové schopnosti a funkční moduly.
`tinycat.publishing` již není core schopnost ani nový modul. Celou entitu a její
vazby definuj ve vlastním schématu; viz [doménová data](domain-storage.md).

Do výběru zdrojové pracovní kopie v `App/modules.php` přidej:

```php
return [
    'tinycat.notes' => 'App/Modules/Notes/module.json',
];
```

Pokud zachováváš Social, ponech i jeho manifest. Samotný adresář
modul neaktivuje. Dostupnost určuje manifest ve složce modulu, aktivaci spravuje
explicitní stav a lifecycle. Vlastní distribuční profil je potřeba jen pro
samostatnou instalační sestavu, ne pro každý modul.

## 2. Registrace stránek a menu

Registrace drž pohromadě: manifest deklaruje standardní administrační stránky,
jejich menu a vazby na assety; existující `src/Module.php` vlastní `register()`
pro API a ostatní HTML routy, `contributions()` pro další typované příspěvky
a `initialize()` pro provozní politiky. U většího modulu může API delegovat do
existujících doménových obsluh; nepřidávej pomocné registrační třídy ani metody,
které pouze přeposílají volání. Doménové zpracování zůstává u svého vlastníka.

Assety, komponenty a jejich klientské závislosti deklaruj v existujících JSON
zdrojích odkazovaných manifestem, aby je build mohl číst bez spuštění PHP.
U administrativních seznamů zapiš `admin` přímo do manifestu modulu. Název,
ikonu, URL ani menu neopakuj v PHP či asset manifestu. Core vytvoří existující
lazy `NavigationItem` pouze pro výslovně vybrané stránky. Vlastní informační
stránky lze dál registrovat přímo, jako v následující ukázce. Pro seznamy
použij deklaraci níže v části 5; její menu ani routu v PHP neopakuj.

`src/Module.php`:

```php
<?php
declare(strict_types=1);
namespace TinyCat\Notes;

use TinyCat\Core\Modules\{Contributions, Module as ModuleContract, NavigationItem, ProvidesContributions};
use TinyCat\Http\{Api, Router};
use TinyCat\Support\Localization;

final class Module implements ModuleContract, ProvidesContributions
{
    public static function register(Api $api): void
    {
        Router::route(['GET', 'HEAD'], '/notes', Pages::listing(...));
        Router::route('GET', '/admin/notes', Pages::administration(...));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(navigation: [
            new NavigationItem('tinycat.notes.admin', static fn (): array => [
                'href' => '/admin/notes',
                'icon' => 'file-text',
                'label' => Localization::t('notes.title'),
            ], 40),
        ]);
    }
}
```

Registrace sestavuje definice. Neprovádí SQL, session, DDL, poštu ani provozní
zápisy. Překlad menu se proto vyhodnotí až v render callbacku. Nižší pořadí
řadí položku výše, podmenu tvoří pole `children`. Ikona musí existovat jako
symbol ve společném [`App/Core/Ui/assets/icons.svg`](../../App/Core/Ui/assets/icons.svg).
Menu nezakládá routu ani nenahrazuje autorizaci její obsluhy.

`src/Pages.php`:

```php
<?php
declare(strict_types=1);
namespace TinyCat\Notes;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Ui\Page;
use TinyCat\Core\Ui\Components;
use TinyCat\Support\Localization;

final class Pages
{
    public static function listing(): void
    {
        $title = Localization::t('notes.title');
        $content = Components::render('notes/intro', [
            'title' => $title,
            'description' => Localization::t('notes.description'),
        ]);
        Page::render(['title' => $title, 'current' => '/notes', 'public' => true], $content);
    }

    public static function administration(): void
    {
        Access::require_admin();
        $content = Components::render('ui/empty-state', [
            'label' => Localization::t('notes.description'),
            'icon' => 'file-text',
        ]);
        Page::render(['title' => Localization::t('notes.title'), 'current' => '/admin/notes'], $content);
    }
}
```

Core sestaví dokument, metadata, jazyky a rám. Veřejná ukázka má vlastní nadpis;
v administraci jej poskytuje horní lišta. Složitější stránka může použít vlastní
PHP šablonu přes `View::render()` a výsledek předat stejnému `Page::render()`.
Šablona pouze vykresluje připravená data, obsluha autorizuje a provádí dotazy.

Homepage a dashboard se nabízejí přes `Contributions.homepages` a `dashboards`
pomocí `EntryPage`; obsluhu `/` a `/admin` vybírá core podle nastavení.
Core Identity nabízí také `tinycat.accounts.login`: hostovi vykreslí přihlášení
přímo na `/`, přihlášeného pošle na bezpečný cíl vlastníka účtu. Pokud cílem
zůstává `/`, zobrazí přehled účtu bez dalšího přesměrování. Tato volba má
nejnižší prioritu, takže automatický výběr dál preferuje funkční modul.
`EntryPage` může přes `navigation: false` nabídnout homepage bez přidání
další položky do veřejné navigace. Vlastní přihlašovací cíle nesměřuj na
`/login`, `/register` ani externí URL; Identity takový cíl nahradí bezpečnou
homepage. Platné explicitní `next` má nadále přednost.
Vlastní routa modulu zůstává samostatná. Jazykové prefixy veřejných URL deklaruj
přes `LocalizedRoute`, včetně povolených query parametrů. Veřejné rozložení
vybírá core z [témat](themes.md); funkční modul žádné téma neregistruje.

## 3. Komponenty, assety a překlady

`assets/components.json` definuje stejné UI pro PHP i JavaScript:

```json
{
  "notes/intro": {
    "tag": "section",
    "attrs": { "class": "section stack stack-gap-16" },
    "children": [
      { "tag": "h1", "children": [{ "get": "title" }] },
      { "tag": "p", "children": [{ "get": "description" }] }
    ]
  }
}
```

Server volá `Components::render('notes/intro', $data)`, klient
`TinyCat.components.render('notes/intro', data)`. Hodnoty jsou bezpečně
vykreslené jako text. Pro stejný seznam či editor nevytvářej druhé ruční HTML
v JavaScriptu. Společné prvky vybírej z `ui/*`; `publishing/*` patří Socialu.

`assets/module.json` určí doručení zdrojů:

```json
[
  {
    "routes": ["/notes"],
    "entries": [],
    "components": ["notes/intro"],
    "styles": [],
    "translations": []
  }
]
```

JS a CSS cesty zde jsou relativní ke kořeni repozitáře, například
`App/Modules/Notes/assets/index.js`. `routes` vybírá konkrétní URL prefix
nebo skupinu `public` či `admin`. Přes `uses` vybírej pojmenované schopnosti
deklarované jejich vlastníky. `publishing.*` vlastní Social a samostatný modul
na ně nesmí spoléhat bez explicitní závislosti na Socialu; nejde o služby core.
Nekopíruj seznamy interních souborů těchto schopností.

Ukázka `lang/cs.json`:

```json
{
  "notes": {
    "title": "Poznámky",
    "description": "Informační stránka modulu Poznámky."
  }
}
```

Stejné klíče doplň ve všech 12 podporovaných jazycích, včetně shody parametrů
a plurálů. Klíče volané JavaScriptem deklaruj v `translations` příslušného scope;
komponentové překlady mají deklarativní závislosti. Tato ukázka předává serverem
přeložené texty a vlastní JS nepotřebuje. Generované katalogy ani `assets/build/`
neupravuj ručně. Podrobnosti: [překlady](../contracts/translations.md).

## 4. Data, migrace a API

Modul bez vlastních tabulek nepotřebuje schema provider. Pro vlastní data
implementuj `ProvidesSchemas`, deklaruj provider `schema` v manifestu a z metody
`schemas()` vrať mapu stabilní ID streamu => `ModuleSchema`: aktuální verzi,
vlastněné tabulky, fresh instalaci a úplnou
posloupnost `SchemaMigration` od verze 1. Soubory patří do vlastního
`migrations/`, deklarovaného v `resources`. [Testovací Notes](../../tests/fixtures/modules/notes/src/Module.php)
ověřuje lifecycle modulu; není vzorem úplného CRUD editoru.

Čerstvé schéma má jediný způsob provedení. Přímá `ModuleSchemas::install` i
podepsaný deployment přes `ModuleSchemas::synchronize` spustí samostatnou
executable `baseline`, je-li deklarována, jinak postupně všechny migrační soubory.
Instalační callback se nedeklaruje a hotová instalace DDL neopakuje. Podepsaný
deployment nepotřebuje načíst nový provider. Archivovaný prefix lze zapisovat
jako uspořádanou mapu `ID => checksum`; ve výsledném descriptoru zůstává původní
číselná verze i `file: null`. Archivovaný prefix vyžaduje executable baseline;
neřetěz ji s historickými datovými převody. Publikované migrace neměň.

Používej vlastní prefix, například `notes_entries`. Modul vlastní celý záznam
a jeho vztahy; neodkazuje na univerzální `content` ani nerozlišuje cizí entity
přes `kind`. Komentáře a přílohy podle potřeby odkazují skutečným FK na vlastní
entitu. Tabulky core nepřihlašuj jako vlastnictví modulu.

Publikované migrační soubory, ID a checksumy jsou neměnné. Změna znamená novou
migraci a aktualizaci současného instalačního schématu; fresh a upgrade musí
dosáhnout stejného stavu. Jediný kontrakt `ProvidesSchemas` zachovává i více
historických streamů. `ModuleSchema::tables` je jediný zdroj vlastnictví tabulek;
bezdatový provider žádný prázdný seznam neimplementuje. `gateRoutes` určuje
automatickou readiness JSON rout a má výchozí hodnotu `true`. Deklarace patří
přímo do registračního vstupu vlastníka; přeposílací třídy pro jednotlivé streamy
nejsou potřeba. Na MySQL má účet `INT UNSIGNED`;
vazby na účet musí mít odpovídající typ. Vlastní entity a jejich vztahy
zapisuj atomicky. Média a metadata připrav před transakcí, staré soubory
maž po commitu.

Povinný framework se vždy inicializuje před funkčními manifesty. `coreApi`
deklaruje jeho kontrakt, aktuálně verzi `2`; starší API se odmítá před načtením PHP.
`requires` potřebuje uvádět funkční modulové závislosti,
nikoli aktivaci povinných služeb core.

API registruj přes předaný `TinyCat\Http\Api`. Databázové API
obal kontrolou připravenosti schématu přes `whenReady`. Server ověřuje oprávnění
při každém čtení i zápisu; zápisy respektují CSRF a společnou JSON obálku.
Resources vracejí data, oprávnění a omezení, nikoli HTML, komponentové definice
nebo překladové identifikátory. Viz [HTTP API](../reference/api.md).

## 5. Administrativní seznamy a modaly

Navazuj na [administrační kontrakt](../contracts/admin-ui-conventions.md).
Selekci a pravidla
vlastní modul, společné chování poskytuje core:

- PHP a AJAX vykreslují stejnou komponentu seznamu.
- Rám tvoří `Core\Ui\Admin\Views::listCard`, `ui/list-toolbar`, tabulka a `ui/pagination`.
- Hledání, filtry, řazení a stránkování sdílejí URL stav a `TinyCat.lists`.
- Nový záznam i editace načtou autorizovaný JSON resource až při otevření.
- Klientský `modal(url, response, id)` sestaví formulář přes `TinyCat.ui`
  a společnou dialogovou factory; hydratace nevytváří skryté editory.
- Obnova seznamu zachová koncept. Historii, fokus, validaci a zavírání řídí
  core; filtry používají společné popovery.

Závazné podrobnosti: [administrace](../contracts/admin-ui-conventions.md),
[modaly](../contracts/modal-contract.md), [popovery](../contracts/popover-contract.md)
a [výběr dat](../contracts/query-selection-standard.md).

Pro běžný CRUD není nutný Social controller. Modul v manifestu deklaruje
`admin` definici s `path`, `endpoint`, `api`, `target`, `component`, `filter`,
`filterId`, `title` a `icon`. Její `editor` může obsahovat `creation` (URL
creation resource), `management` (URL s jedním `{id}`), `fields` (vlastní
komponenta polí), `title`, případně `method` a `submit`. Core `admin-resources`
načte resource při otevření, sestaví společný formulář, pro vytvoření použije
POST na `api` a pro úpravu `method` na `api/{id}`; `item.id` v resource
rozlišuje editaci. Vlastník dodá autorizované endpointy, validaci, data seznamu,
komponenty a jejich assetové a překladové závislosti. Mazání a doménově zvláštní
chování vyžaduje vlastní autorizovaný endpoint a odpovídající deklarovanou akci.

Například fragment manifestu modulu s `httpNamespace: "notes"`:

```json
{
  "menu": {"title": "example.records", "icon": "list", "order": 40},
  "admin": {
  "example.records": {
    "path": "records", "api": "records",
    "load": "Records::listing", "assets": "notes.admin", "menu": 10,
    "target": "#records-list", "component": "example/records-list",
    "filter": "example/records-filter", "filterId": "records-filter",
    "title": "example.records", "icon": "list",
    "editor": {
      "creation": "records/creation", "management": "records/{id}/management",
      "fields": "example/record-fields", "title": "example.new_record", "method": "PATCH"
    }
  }
  }
}
```

`Records::listing()` je vlastní callback vracející data seznamu. Core přidá
GET `/admin/notes/records`, před načtením dat vyžaduje administrátora a zavolá
společný `Definitions::page()`. Pro zvláštní akce stránky doplň
vlastní komponentu `actions`, která dostane data seznamu a vykreslí pouze
spouštěče přes `ui/modal-trigger`. Ikonu standardního vytvářecího tlačítka
upraví `editor.icon`. `handler` používej až pro skutečně odlišný HTTP tok,
nikoli pro sestavení tlačítka a společného seznamového rámu.
Modul registruje API endpointy a dodá seznamový resource i oba editovací
resources. Pro jejich URL lze dál použít `Definitions::route()`.
Komponenta
polí dostane data resource a `dialog_id`. `endpoint` řídí čtení a navigaci
seznamu, `api` základní URL zápisu; parametr `target` určuje obnovovaný seznam.

V existujícím `assets/module.json` pojmenuj odpovídající balík `id: "notes.admin"`.
S `routes: []` vybere core balík na všech stránkách, které na něj odkazují;
explicitní `routes` může pokrýt i další stránky. Komponenty a překlady zůstanou
v tomto balíku, definici `admin` v něm neopakuj. `menu` položky je celočíselné
pořadí odkazu ve skupině; bez něj stránka zůstává dostupná bez položky menu.
PHP callbacky ani pořadí menu se neposílají klientovi. Ručně napsaný příspěvek
`NavigationItem` ani druhou registraci stejné GET routy nepřidávej.

## 6. Další příspěvky a inicializace

`contributions()` vrací `Contributions`. Přidávej pouze používané části;
callbacky se při registraci neprovádějí.

| Pole | Kontrakt / význam |
| --- | --- |
| `navigation` | `NavigationItem`: administrativní menu. |
| `homepages`, `dashboards` | `EntryPage`: kandidáti pro `/` a `/admin`. |
| `widgets`, `localizedRoutes` | `DashboardWidget`, `LocalizedRoute`: dashboard a jazyky URL. |
| `tasks`, `maintenance` | `ScheduledTask`, `MaintenanceTask`: úlohy a údržba. |
| `componentLookups` | `ComponentLookup`: lazy prezentační metadata pro sdílené komponenty. |
| `settings`, `configOverrides` | `SettingsSection` a provozní nastavení vlastníka; prezentace editoru se odvozuje ze stejné deklarace (viz níže). |
| `notificationTypes` | `NotificationType`: typy oznámení, hydratace a odkazy. |
| `search`, `sitemaps`, `embeds` | `SearchSource`, `SitemapSection`, `EmbedSource`: hledání, sitemap a oEmbed. |
| `health`, `temporaryDirectories` | `HealthProbe`, `TemporaryDirectory`: diagnostika a dočasné soubory. |

Úlohy včetně ručního tlačítka a CLI používej přes Core/Tasks, nikoli voláním
pracovního callbacku mimo runner. Core poskytuje `FeedParser` bez publikačních
pravidel. Importní průchod a mapování do domény vlastní modul;
viz [importy Socialu](../operations/feed-imports.md).
`ScheduledTask` používá ID `[a-z][a-z0-9_.-]{0,39}`; `all` je rezervované
pro výběr všech úloh. Výchozí parametry jsou celá čísla, další povolené
parametry jednotlivých transportů deklaruje `modeOptions`. Volitelné
`batchOption` odkazuje na výchozí parametr, který HTTP trigger přijímá také
jako `batch`; core nezná doménové názvy parametrů. Normalizace proběhne jednou
před spuštěním vybraných úloh a stejné hodnoty dostane historie i callback.
Neplatný konkrétní cíl odmítni; nepřeváděj ho na spuštění celé dávky.
`healthAge` a `detail` jsou lazy callbacky vlastníka; registrace nečte DB.
`detail` dostane kanonický resource běhu. Pro společný detail může doplnit
`details`: seznam položek s `title`, volitelným `status` (`name`, `code`) a
`rows` (`name`, `value`). Tasks je zobrazí ve společném modalu a tabulce.
Specifické doménové UI může vlastník připojit přes `componentExtensions`
sdíleného `scheduler/run-detail`. API nevrací HTML ani názvy komponent.
Bez aktivního vlastníka zůstane dostupný základní detail.
Definici úlohy předávej jako `ScheduledTask` v `Contributions::tasks`;
nepřidávej souběžnou registraci přes pole získané z `definition()`.
Tasks vlastní registraci, parametry, spouštění, plánování, souběh, zámky,
historii a společnou administraci. Scheduler je jeho vnitřní mechanismus;
`ScheduledTask` je zachovaný název kontraktu také pro ručně spustitelnou práci.
Nová úloha potřebuje definici a handler, nikoli vlastní aplikaci nebo historii.
Health vlastní sondy, vyhodnocení a upozornění; `site-health` přispívá do Tasks
stejně jako `cleanup` a modulové importy. `Tasks/Health/Checks::scheduler` sleduje stáří a
chyby běhů podle lazy `healthAge`, nespouští diagnostiku.
Nedávné běhy poskytuje `Tasks/History::recent`, s vyřazením zvolených stavů
před omezením počtu. Administrační adaptéry používají `Tasks/Actions::execute`;
nové klienty připojuj na `POST /api/scheduler/tasks/{task}/runs`.
Podrobné návaznosti rozebírá [transport](modules.md).

Pro runtime rozšíření implementuj `InitializesModule`, deklaruj provider
`services` a v `initialize()` připoj vlastní politiky či callbacky.
Inicializace nenahrazuje instalaci nebo migrace. Životní cyklus účtu rozšiřuje
`ProvidesLifecycle`; cleanup musí fungovat i pro nainstalovaného neaktivního
vlastníka. Jednoduché vazby mohou uklízet databázové kaskády.

Souborový orphan cleanup může výslovně deklarovat
`new MaintenanceTask('owner_file_orphans', $cleanup, whenInactive: true)`.
Výchozí hodnota je `false`; opt-in není zapnutí běžných úloh vypnutého modulu.
Callback musí být opakovatelný, omezený, chránit čerstvé přípravy a před mazáním
vyhodnotit reference všech nainstalovaných vlastníků. Podrobnosti určuje
[kontrakt modulu](../contracts/module-contract.md#zdroje-a-životní-cyklus).

## 7. Ověření a nasazení

Dokonči ucelenou funkci včetně API, UI, překladů a lifecycle. Během práce
používej cílené existující runnery podle dotčených konzumentů. Úplný
`composer preflight` vyžaduje pouze plošný dopad, který nelze pokrýt vymezenou
sadou; řiď se [rozsahem ověření](../../AGENTS.md#rozsah-ověření-podle-dopadu).
Nepřidávej kopii úplné integrační sady pro každý modul.

| Oblast | Co ověřit |
| --- | --- |
| Registrace | Závislosti, unikátní ID, čisté registry a konflikty rout. |
| Data | Fresh, upgrade, rollback, atomické zápisy a odstranění dat. |
| API | Oprávnění, CSRF, cizí ID a druh, skrytý či budoucí obsah. |
| UI | PHP/JS paritu, lazy modaly, koncepty, mobil a existující ikony. |
| Zdroje | Překlady, asset závislosti a per-scope rozpočty. |
| Kombinace | Modul samostatně, s dalšími moduly a po vypnutí bez ztráty dat. |

Příkazy jsou v [AGENTS.md](../../AGENTS.md#ověření) a [testovací sadě](../../tests/README.md).
Hranice hlídají `tests/quality/module-boundaries.php` a `dependencies.php`,
metadata a zdroje `module-catalog.php`, `module-resources.php` a `runtime-registries.php`.
Inventář obnovuj přes `python tools/assets/ui-inventory.py`.

Modul může být součástí distribuce, samostatným ZIPem nebo ručně přidanou složkou.
Zkopírování adresáře jej zpřístupní ve správci jako vypnutý, bez spuštění PHP;
instalaci schématu a aktivaci provádí až výslovná operace správce modulů.
CLI a podepsané balíčky popisuje [provozní návod](../operations/module-deployment.md).
Místní živé ověření používá [Laragon prostředí](local-environment.md);
destruktivní scénáře patří do izolovaných fixtures.

## 8. Samostatný instalační ZIP

```powershell
php tools/release/build-module.php --module=modules/Notes --version=1.0.0 --output=.work/releases/modules
```

Builder ověří manifest, poskytovatele, zdroje a migrace. ZIP obsahuje kořenový
`package.json`, `module.json` a vlastní soubory modulu. Popis zaznamenává ID,
verzi balíčku, minimální PHP/core, checksumy všech souborů a neměnnou historii
migrací. Verze balíčku je nezávislá na verzi core. Výchozí minimum core je
aktuální verze builderu; `--minimum-core=X.Y.Z` sniž pouze při ověřené
kompatibilitě se všemi použitými kontrakty.

Administrátor otevře `/admin/modules`, zvolí **Nahrát modul** a potvrdí přístup
PHP kódu k aplikaci. Nahrávej jen důvěryhodné balíčky: checksumy ověřují
integritu, nikoli autora. Maximální ZIP má 32 MiB; PHP a webserver mohou mít
nižší limit. První nahrání modul pouze zaregistruje jako vypnutý. Teprve
zapnutí instaluje jeho schéma a připojí runtime příspěvky.

CLI ekvivalent, spouštěný z cílové instalace:

```powershell
php App/Console.php module-install C:/packages/vendor-notes-1.0.0.zip
php App/Console.php activate vendor.notes
```

Novější ZIP se stejným ID, adresářem a namespace aktualizuje samostatný modul,
zachová jeho aktivaci a data a provede nové migrace již instalovaného schématu.
Historické migrace nesmí změnit. Aktualizace používá společný zámek, údržbu,
journal a obnovitelnou zálohu jako updater. Vypnutí zachová data; destruktivní
odinstalace není součástí správce. Online katalog používá stejnou instalaci
a obnovu; postup a podpisová pravidla popisuje
[provozní návod](../operations/module-deployment.md#online-katalog-modulů).

Lokální registr `App/module-packages.json` doplňuje podepsanou distribuci;
neupravuj ho ručně. Aktualizace core samostatné moduly zachovává a odmítne
kolizi jejich souborů. Modul dodávaný přímo distribucí se
aktualizuje distribučním updaterem, nikoli samostatným ZIPem. Pro čisté core
lze sestavit `build-update.php --assembly=core`; `--active=` ponechá všechny
dostupné volitelné moduly vypnuté.

## Společný inventář dostupných modulů

Build celé platformy a vývojové kontroly načítají manifesty přímo z
`App/Modules/*/module.json`; další centrální seznam se neupravuje. Samostatný
build modulu vybere jeho manifest a tranzitivní závislosti. Inventář pouze čte
JSON a nespouští PHP modulů. Stejný inventář určuje dostupnost ve správci;
samotné nalezení modulu jej neaktivuje. Aktivace zůstává explicitní
v `App/modules.php`, distribučním plánu a registru instalovaných balíčků.

## Nastavení bez klientské registrace

Pro běžné administrační seznamy a editory lze podobně využít deklaraci `admin`
ve vlastním asset manifestu; viz [kontrakt administrace](../contracts/admin-ui-conventions.md#declared-list-and-editor-wiring).
HTTP obsluhy, dotazy, oprávnění a zvláštní UI dál implementuje vlastník.

Modul přispívá lazy `SettingsSection` přes `Contributions.settings`. Callback vrací
sekci s `label`, `icon` a `fields`; každé pole obsahuje `key`, `type`,
`label` a podle potřeby `default`, omezení, `help`, `placeholder` či `span`.
Překládané `label`, `help` a `placeholder` deklaruj jako `['t' => 'owner.key']`.
Core je přeloží pro serverové konzumenty a zachová jako překladové výrazy pro
klientské komponenty. Podporované jsou také doslovné texty. Sekce stejné skupiny
se slučují; klíč pole má jediného vlastníka.

Core Settings derives one `ComponentLookup` named `settings.metadata` for section
labels, field presentation and format examples. Owners are evaluated once per
lookup operation. PHP and browser components share the result, including inferred
translation dependencies; values, defaults, options and callbacks stay outside
this presentation catalog. Forms and dialogs are created only when opened.

`GET /api/settings/editor` nadále vrací autorizovaná data a omezení bez HTML,
překladových klíčů a komponentových definic. Aktuální hodnoty se načítají až při
otevření společným resource loaderem. Modul nepotřebuje `settings-presentation.js`
ani opakování překladových závislostí těchto popisků v asset manifestu; katalogy
a samotné definice dál vlastní modul. Core nezná jeho název ani klíče nastavení.
Vypnutý nebo chybějící vlastník nepřispívá sekcí ani prezentačními metadaty.


### Settings values and private storage

`Core/Settings/Sections::normalize` validates values for both initial installation
and later saves. An optional `normalize` callback receives the already validated
value and returns `[value, storageType]`. It must not rebuild its field definition
or call the HTTP administration layer. Use `group` with `fields` for nested data;
partial writes retain omitted children and blank passwords, while unknown children
are rejected. Use `flags` with `options` for a complete named checkbox selection;
omitted flags are false.

`password` fields are private automatically; other fields may declare
`sensitive: true`. A group containing a private child is also private. The editor
removes private values recursively and the settings list returns private entries
as `null`. Technical writes outside the editor must call
`Store::setSetting(..., sensitive: true)`. The existing `autoload = 0` flag keeps
private values out of the shared cache. The cache contains only their names so
unknown ordinary keys still use their fallback without an extra database query.
Changing an existing field's sensitivity requires an explicit data migration.

Saves validate before writing and commit atomically. A failed deferred effect
returns `settings_post_commit_failed` with `details.committed = true`, preserving
committed values and file references rather than claiming complete success.

### Public search presentation

`SearchSource` declares a translation key in `label`, a lazy search callback
returning `items`, `cursor` and `done`, and optionally a suggestion callback.
Use named arguments for `minimum`, `suggestMinimum`, `order` and `icon`.
Core normalizes and bounds input and consumes one technical budget for the
whole request. It owns CAPTCHA and `/api/search/challenges`; do not register
a challenge endpoint or attach the same rate-limit callback to every source.
The optional `authorize` callback checks source-specific access before its SQL;
it does not own the shared request budget. SQL, visibility and cursors stay with
the module. Stateless search feeds call `Search::guard(stateless: true)` before
selecting data, sharing the IP ceiling without authentication or CAPTCHA state.
Account search allows 900 attempts per hour independently of Social reputation;
autocomplete allows 120 per minute and guests 120 searches per five minutes.

An existing `SearchSource` can declare named `icon` and `render` arguments.
The optional renderer accepts the selected canonical items and returns HTML
rendered through the owner's shared component catalog. It is lazy and used only
by the public HTML search page, never by registration, suggestions or JSON query.
Do not rerun candidate selection in it; batch-hydrate only the selected visible
IDs if rich cards need additional data. Keep canonical API items free of HTML,
component names and translation identifiers. Sources without a renderer use the
core identity rows. Core derives source navigation and cursor links from the same
active registrations; no extra endpoint or sidebar registration is necessary.
For other public pages, `Page::render` accepts `navigation` entries with `label`,
`icon`, `url`, `active` and renders the same responsive public workspace.


### Dashboard widgets

Add `DashboardWidget` entries to the existing `Contributions.widgets` collection.
No second endpoint, registry or core domain switch is required. For example, a
shop owner can supply a bounded order list lazily:

```php
new DashboardWidget(
    'shop.recent-orders',
    static fn (): array => DashboardData::recentOrders(limit: 5),
    order: 40,
    type: 'list',
    title: static fn (): string => Localization::t('shop.recent_orders'),
    icon: 'file-text',
    visible: static fn (): bool => Access::canViewOrders(),
)
```

Here `DashboardData` and `Access` belong to the example shop module. The callback
returns `['items' => [['label' => '...', 'url' => '/admin/...', 'detail' => '...',
 'time' => '...']], 'url' => '/admin/...']`. The owner controls SQL, permissions,
ordering, formatting and translations; the host controls the frame and responsive
layout. Do not fetch orders during registration or add shop tables to core.
Metrics and status widgets use the same registration. The custom type accepts an
owner component-rendered body where a standard type is insufficient. See the
[dashboard contract](../contracts/admin-ui-conventions.md#registered-dashboard-widgets-and-cache-diagnostics).

Statistics can instead join the core selector through `Contributions(statistics:
[new DashboardStats(...)])`. Supply a stable owner-scoped ID, translated group
label, lazy `load` callback and metadata-only `fields` callback. The loader returns
`['items' => [['key' => 'orders', 'value' => 12]], 'url' => '/admin/orders']`;
`fields` returns `['orders' => ['label' => ['t' => 'shop.orders']]]`. Counts stay
canonical integers; the shared component catalog owns their labels. Registration
and field metadata must not execute SQL. Add `visible` for narrower authorization.

## Provider kinds and translation ownership

The manifest accepts exactly `routes`, `schema`, `contributions` and `services`.
Settings, tasks, navigation and health checks are typed contributions; they are
not separate provider kinds. Metadata and runtime validate the same contracts.

Translation-source ownership uses `<module-id>/translations` and
`<module-id>/emails`, independent of the PHP namespace leaf. Different modules
may both end their namespace with `Billing`. Their actual message keys must
still have distinct ownership and keep the translation-contract locale parity.
This internal source identity does not rename application or email message keys.

## File attachments

See the [file capabilities and lazy owner purposes](../contracts/files.md) for attachment policy, private documents, reference protection and module examples.

## Export definitions

Owners declare lazy `Contributions(exports: [...])` entries using `ExportDefinition`.
Core supplies PDF/CSV/XLSX generation and download/temporary/stored output lifetimes;
see the [export contract and module example](../contracts/exports.md).
