# Kontrakt funkčního modulu

Kanonické zdroje referenčních modulů tohoto repozitáře jsou v
`modules/<Name>/`. Instalační a runtime cesta zůstává `App/Modules/<Name>/`;
stejně se jmenuje ignorovaná vývojová kopie vytvářená explicitním
`tools/modules/prepare.php`. Následující pravidla vlastnictví a vnitřní struktury
platí pro obě podoby. Přesun zdrojů nemění ID, namespace ani migrační checksumy.

Tato pravidla platí pro Social i nové aplikace nad TinyCat. Praktický postup a
manifest ukazuje [manuál autora](../development/module-authoring.md).

## Vlastnictví a vstup

- Jeden modul představuje jednu vypínatelnou funkci. Má jeden manifest a veřejný
  registrační vstup `src/Module.php`. Vnitřní složky jsou implementace vlastníka,
  nemají vlastní aktivační ID, katalogy ani start aplikace.
- Manifest deklaruje pouze použité providery `services`, `routes`, `schema` a
  `contributions`. Nastavení, úlohy, navigace a další rozšíření jsou typované
  příspěvky `Contributions`; nevytvářej jejich druhý registrační mechanismus.
- Core nesmí importovat volitelný modul. Import jiného modulu vyžaduje jeho ID
  v `requires`. Kontrola závislostí čte namespace a závislosti z manifestů,
  nepoužívá seznam vestavěných produktů.
- Vstup skládá registrace a deleguje provozní práci. SQL, zápis dat, soubory a
  doménová pravidla patří konkrétnímu vlastníkovi uvnitř modulu.

## Registrace a provoz

### HTTP namespace vlastníka

Manifest s providerem `routes` povinně deklaruje `httpNamespace`, například
`"httpNamespace": "notes"`. Jde o stabilní URL segment, nikoli aktivační ID
ani PHP namespace. Formát je malé ASCII písmeno následované písmeny, číslicemi
a případnými pomlčkami mezi neprázdnými částmi. Namespace musí být jedinečný
v celém metadata-only inventáři, tedy i mezi neaktivními moduly. Kolize vyřadí
všechny kolidující zdroje; nezapíná se první nalezený adresář. Core servisní
kořeny včetně `users`, `settings`, `scheduler`, `notifications`, `site`,
`site-health`, `modules`, `updates`, `search`, `installation` a `cron` jsou rezervované.

Doménová API mají výhradně `/api/<httpNamespace>/...`, administrační stránky
`/admin/<httpNamespace>/...`. Provider dostává existující `Api` s kontextem
vlastníka. `whenReady()` i `forPublicWeb()` kontext zachovají; prefix nemění
oprávnění operace, CSRF, dostupnost schématu ani veřejného webu. Registrar
odmítne cizí API a router ověří i přímé registrace při atomickém dokončení
provideru.

Registrátor nadále přijímá plnou API cestu nebo cestu bez segmentu `/api`:
například `$api->get('/notes/records', ...)` registruje `/api/notes/records`.
Namespace se ověřuje, nepřidává se podruhé ani se neodvozuje z názvu PHP třídy.

Úzký seznam `legacyReadRoutes` může deklarovat přesné GET/HEAD route patterns
pro doložené staré odkazy. Výslovně deklarované publikované API odkazy mohou použít tentýž
`Api::get` handler, oprávnění, readiness i public-web scope jako kanonická cesta;
mutation API přes ně neprocházejí. Výjimky musí mít důvod a plán odstranění.
Rezervované Core kořeny nelze tímto seznamem obejít.

### Provozní registrace

- Načtení metadat ani sestavení příspěvků nevyžaduje databázi, session, síť nebo
  zápis na disk. Callback předávej jako callable; nevyhodnocuj jej při registraci.
- Zachovej také odložené načtení provozních tříd: `static fn () => Handler::run()`
  může odložit autoload až na spuštění, zatímco `Handler::run(...)` ověřuje metodu
  již při sestavení callbacku. Tyto zápisy nezaměňuj plošně kvůli délce.
- `initialize()` nastavuje pouze procesové politiky a cache. Nevytváří tabulky,
  nečte provozní data ani neprovádí skryté migrace.
- Modul vlastní celý agregát, SQL, autorizaci a viditelnost. Využívá společné DB,
  HTTP, Tasks, Settings, Mail a UI mechanismy. Nepřidává jejich lokální kopie.
- `Api` registruje transport, aplikační služba provádí operaci, `Pages` připravuje
  stránku a komponenty vykreslují. HTTP resource nevrací HTML ani definice UI.
- U modulu členěného na oblasti skládá `Module` pojmenovanými privátními metodami
  jejich API a HTML routy;
  vlastní JSON endpointy deklaruje příslušná `Api`. Nemíchej další endpointy do
  registračních pomocníků. Sociální profily používají `/api/social/profiles`, správu
  identity poskytuje core pod `/api/users`. Sdílené hledání hostuje core;
  vlastník přispívá zdroji a kurzorovými daty, ne paralelním výsledkovým API.
- Nastavení vlastní jednu PHP definici sekcí, polí, validace a popisků. Úloha
  vždy běží přes core runner se zámkem a historií; CLI není alternativní cesta.

## Zdroje a životní cyklus

- PHP, migrace, překlady, komponenty, e-maily a privátní assety zůstávají pod
  kořenem modulu. Jejich zdrojem je manifest, nikoli seznam domén v core.
- Serverové HTML a AJAX sdílejí komponentové definice. Modaly, popovery, formuláře,
  navigace, tokeny a dva responzivní režimy dodržují společné UI kontrakty.
- Stránku předávej `Core/Ui/Page::render()`, které vybírá administraci a téma.
  Modul poskytuje obsah a metadata, nikoli registraci tématu nebo vlastní
  výběr globálního rendereru. Veřejný shell vybírá core.
  Volitelný [lokální veřejný layout](../development/themes.md) nevyžaduje
  funkční modul a nepřepisuje komponenty vlastníka ani přihlašovací stránky.
- Administrační seznamy skládej přes `Core/Ui/Admin/Definitions::page()`.
  Vlastní důvěryhodné HTML akcí může dodat vlastník jako třetí argument;
  titulek, seznam a rám kvůli vlastnímu tlačítku nekopíruj do stránky modulu.
- Nový modul používá jeden schema stream. Více historických streamů Socialu je
  kompatibilita publikovaných instalací, nikoli vzor pro novou aplikaci.
- Publikované ID a checksumy migrací jsou neměnné. Změna má novou migraci a
  odpovídající fresh schéma. Vypnutí zachovává data; jejich nainstalovaný vlastník
  dál poskytuje potřebný úklid účtu a reference souborů.
- Výsledek `MaintenanceTask` obsahuje `changed`, `has_more` a případnou chybu
  `error`. Volitelné `inspected` udává skutečně prohlédnuté položky, včetně
  zachovaných souborů a podadresářů; není to počet smazaných položek ani
  přidělený batch. Core jej zachová v historii a zobrazí ve společném detailu.
- `MaintenanceTask::whenInactive` má výchozí hodnotu `false`. Vlastník může
  výslovně povolit svůj omezený orphan úklid souborů i po deaktivaci. Core přibírá
  pouze tyto příspěvky nainstalovaných neaktivních vlastníků, každé ID nejvýše
  jednou; nespouští jejich inicializaci, routy ani ostatní callbacky. Odinstalovaný
  vlastník se nezapojuje jen proto, že jeho zdroje zůstaly na disku. Úklid běží
  přes chráněný core runner, kontroluje reference všech nainstalovaných vlastníků
  a stáří příprav a zachovává rozpočty i checkpointy. Chybějící manifest nebo PHP
  provider zastaví mazací část před prvním unlink; neúplná mapa není prázdná mapa.

## Úlohy a jejich administrativní výchozí hodnoty

`ScheduledTask::adminOptions` may override declared integer defaults for manual
administration only. Explicit options take precedence; CLI and HTTP defaults do
not change. The administrative task list displays these manual defaults. A task
owns its lazy `detail` callback and contributes generic detail sections; Tasks
does not interpret module-specific maintenance IDs or results.

## Povinné ověření

Ověř prázdné core, samotný modul, vypnutí a opětovnou aktivaci. Registrace musí
fungovat bez provozní DB; vypnutý modul nesmí dodávat routy, běžné úlohy ani
klientské zdroje. Obecné kontrakty testuj malou fixture v `tests/fixtures/modules`,
ne dalším distribuovaným produktem. Doménové scénáře patří vlastníkovi.

Kontroly `module-catalog`, `module-resources`, `module-boundaries`, `dependencies`
a podepsaný `module-lifecycle` jsou společné vstupy. API, překlady, UI a release
ověř podle dopadu v [pravidlech repozitáře](../../AGENTS.md#ověření).

## Aktuální Social

`Module.php` sestavuje jediný `Contributions` vlastníka `tinycat.social`.
Core `Registries` kontroluje duplicity a řadí příspěvky všech vlastníků; modul
nevytváří vnitřní registry ani další vlastníky. Pojmenované privátní metody
oddělují registraci rout, politik identity a interní publikační politiky Socialu.
`Posts` vlastní příspěvek,
jeho zápis, čtení, feed, tagy, odkazy a přílohy; `Discussion` komentáře a reakce;
`Profiles` veřejné profily a sledování, `Bots` importy a boty, `Moderation` moderaci,
`Search` hledání a `Site` veřejné stránky a příspěvky do core prezentace. Toto členění nevytváří
další framework ani samostatné moduly. Přesuny musí aktualizovat všechny volající
a nesmějí měnit historická ID, endpointy nebo data jen kvůli názvosloví.

Novou pomocnou třídu odděluj podle samostatné odpovědnosti. Jedno přeposlání do
komponenty, accessor cache nebo jediný dotaz automaticky nevyžaduje vlastní soubor.
Malý adaptér má smysl, pokud drží konkrétní kontrakt nebo politiku, například
`Posts/ImageStorage`. Neslučuj HTTP orchestrace a doménové zápisy kvůli počtu souborů.

Blog byl z aktuálních zdrojů odstraněn. Historické releasy a audity popisují
tehdejší stav; nejsou šablonou nového modulu. Instalovaný historický vlastník se
nesmí obejít přepsáním deploymentu ani smazáním dat.

Jediný schema kontrakt `ProvidesSchemas::schemas()` vrací mapu stabilních
historických ID streamů na `ModuleSchema`. `ModuleSchema::tables` je autoritativní
inventář tabulek pro registraci, build i explicitní lifecycle. Bezdatový provider
nepotřebuje schéma ani prázdný seznam tabulek. Kolize tabulek a streamů se odmítají
před registrací první routy, bez SQL a instalačních callbacků. Všechny historické
streamy Socialu zůstávají zachované.

`repairOnInstall` povoluje opakovanou opravu idempotentního DDL při explicitní
instalační synchronizaci; `gateRoutes` zapíná automatickou readiness JSON rout
modulu. Nové moduly používají výchozí hodnoty `false` a `true`. Core a Social
zachovávají své dosavadní explicitní readiness a opravy DDL pomocí `true` a `false`.
Podepsaný updater rekonstruuje schémata z ověřených descriptorů a migračních
souborů, nikoli z providerů již načtených v PHP. Publikované formáty descriptorů,
ID streamů, verze a checksumy se nemění.

Aktivace přijímá pouze ID modulů a doplňuje jejich skutečné závislosti.
Pořadí registrace určuje validovaný katalog. Skupiny aktivace neexistují.

Social používá přímo `Posts/PostCreation`, `InlinePresentation` a `TextResource`;
textové politiky nejsou příspěvkový kontrakt ani registry ownerů/kindů.
Komentáře zachovávají vlastní pravidla URL a autorizovanou historii
`Discussion/Comments::readHistory()` / `appendHistory()` nad `comments_diff`.
Editor účtu definuje výhradně `Core/Identity/Views::accountEditorId()` a
`accountEditorUrl()`; modul předává ID účtu a volitelný fokus autorizovanému
JSON resource. Formuláře a modalový lifecycle se neduplikují.

### Současný kontrakt schémat a záložek

Stav schématu se odvozuje pouze ze souvislých záznamů migračního journalu.
`ModuleSchemas::state()` vrací jen `version`, případně null bez historie.
`ModuleSchema` podporuje aktuální fresh baseline a neměnnou migrační historii
včetně archivních prefixů a checkpoint ochran. Historické adopční callbacky
a operace `legacy` v balíčku schématu se odmítají. Existující nespravované tabulky
se neadoptují. Nasazení vyžaduje dokončený přechod původních zdrojů 9.0.5;
každá zbylá tabulka `module_installations` blokuje změnu schématu.

Social již neregistruje stará přesměrování `/admin/bots` a `/admin/moderation`
ani nepřepisuje staré modalové fragmenty a historii. Používej kanonické odkazy
`/admin/social/...`. Jeho `legacyReadRoutes` obsahuje pouze dvě trvalé GET adresy
resolverů odkazů příspěvků a komentářů pod `/api/statuses/.../links/...`, které
jsou uložené v obsahu a feedech. Obecná registrace přesných čtecích adres zůstává.

## File attachments

See the [file capabilities and lazy owner purposes](files.md) for attachment policy, private documents, reference protection and module examples.

## Export definitions

Owners declare lazy `Contributions(exports: [...])` entries using `ExportDefinition`.
Core supplies PDF/CSV/XLSX generation and download/temporary/stored output lifetimes;
see the [export contract and module example](exports.md).
