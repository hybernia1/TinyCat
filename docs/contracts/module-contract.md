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

### Standardní struktura a deklarativní administrace

Moduly používají jediný manifest `format: 2`. `providers` je seznam použitých
druhů (`routes`, `schema`, `contributions`, `services`); každý odkazuje na vlastní
`src/Module.php`. Mapy providerových tříd ani formát 1 se nepřijímají. Bez `resources` core
vybere existující standardní `lang/`, `emails/`, `templates/`, `migrations/`,
`assets/module.json`, `assets/components.json` a `assets/component-extensions.json`.
Explicitní `resources` výchozí výběr nahrazuje, `{}` jej vypne. Cesty procházejí
stejnou kontrolou vlastnictví a symlinků jako explicitní zdroje.
Inventář ani tyto konvence nespouštějí PHP či aktivaci.

`admin` v manifestu propojuje existující definici seznamu/editoru s pojmenovaným
assetem (`assets`) a lazy callbackem vlastníka: `load` vrátí data pro společnou
`Definitions::page()`, nebo `handler` obslouží odlišný HTTP tok. Běžné akce
deklaruj jako komponentu `actions` se stejnými daty seznamu. Použij
právě jednu možnost ve tvaru `Class::method` relativně k namespace modulu. Core
registruje GET routu atomicky se stejným providerem; před callbackem vyžaduje
administrátora a ověří vlastnictví PHP třídy. Neprovádí doménové dotazy při registraci.
Endpointy nadále explicitně registruje modul přes předané `Api`, se samostatnou
autorizací, CSRF a automatickou kontrolou schématu vlastníka.

Relativní `path` dostane `/admin/<httpNamespace>/`, `api`, `endpoint` a URL editoru
`/api/<httpNamespace>/`. Bez `endpoint` se použije `api`; absolutní cesty smějí
patřit pouze stejnému vlastníkovi. Název assetu musí odpovídat právě jednomu `id`
v asset manifestu vlastníka. Prázdné `routes` tohoto assetu odvodí core ze všech
připojených stránek; explicitní scope zachová i další stránky používající stejný
balík. Definice seznamu a editoru se nepíše znovu do asset manifestu.

Volitelné `menu` modulu má `title` (překladový klíč), `icon` a celočíselné `order`.
Pouze stránky s celočíselným `menu` přispějí odkazem v daném pořadí. Core z těchto
metadat vytvoří běžný lazy `NavigationItem` v `Contributions`; nejde o druhý registr.
Překlady se vyhodnotí při vykreslení. PHP callbacky, vazba na asset a pořadí menu
se neposílají do klientských definic. Stejnou stránku ani menu neregistruj podruhé
ručně. Ukázku a vývojové příkazy uvádí [manuál autora](../development/module-authoring.md).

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
owns its lazy `details` callback, which receives the canonical run and returns
a list of sections (`title`, optional `status`, and `rows` of named values).
Tasks attaches these sections without allowing the owner to replace execution
metadata. Historical domain snapshots remain in the stored summary. Tasks does
not interpret module-specific maintenance IDs or results. Defer a callback in
another class with a closure: creating its first-class callable would autoload
that class during registration.

Module replacement backs up both replaced and retired files before mutation.
It applies the new files and removes retired inputs before invoking lifecycle
callbacks: a callback can rebuild convention-discovered assets, which must not
read an obsolete component extension. Standard rollback restores retired files
alongside the previous package metadata and database snapshot.

Údržba používá `MaintenanceTask`; běh dostává velikost dávky a předchozí
`checkpoint` vlastníka jako druhý argument. Vrací `changed`, `has_more`
a případně nový `checkpoint`. Core ukládá stav jednotlivých účastníků do
historie úlohy `cleanup`, předává jej dalším běhům a při chybě zachová poslední
úspěšný stav. Modul kvůli kurzoru nezakládá vlastní soubor ani nastavení.
Samostatné `runTask()` přijímá stav výslovně a vrací jej volajícímu.

Pro omezené SQL mazání použij `Database/Retention::task()`. Několik retenčních
pravidel jednoho vlastníka spojí `Retention::group()` pod stávajícím ID údržby;
při selhání zachová počty již dokončených kroků. SQL a publikační limity
zůstávají u vlastníka dat, nikoli v univerzálním seznamu core.

Soubory uklízí `Core/Files/FileStorage` podle identity, ochranného stáří
a deklarovaných referencí, včetně nainstalovaných vypnutých vlastníků.
Modul nastavuje formát identity a podobu referencí, neopakuje průchod diskem.
Rastrová politika z `FilePurpose` je zároveň zdrojem limitů pro API a náhledy.
Zápisy, odstranění a sloučení schránkových notifikací provádí
`Core/Notifications/Delivery`; modul dodává výběr svých předmětů a mapování
jejich identit. Typové oddělení předmětů musí zůstat zachované.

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

Modulové PHP API má `coreApi: 3`. `ModuleSchema` deklaruje pouze verzi, tabulky,
historii, volitelnou fresh baseline a `gateRoutes`; instalační callback ani
`repairOnInstall` neexistují. Archivovanou historii lze zapsat jako uspořádanou
mapu `ID => checksum`; pořadí určuje původní číselné verze. Spustitelné kroky
deklaruje `SchemaMigration`. ID, pořadí ani checksumy publikované historie se nemění.
Přímá instalace i podepsaná synchronizace používají stejný executor: fresh baseline,
je-li deklarována, jinak všechny spustitelné migrace. Hotová instalace DDL neopakuje;
změna schématu patří do nové migrace. Přerušené DDL obnovuje společný lifecycle
ze snapshotu, nikoli opakovaná doménová oprava při startu instalátoru.
`gateRoutes` zapíná automatickou readiness JSON rout a má výchozí hodnotu `true`.
Core a Social zachovávají dosavadní explicitní readiness hodnotou `false`.
Interní metadata povinného frameworku zachovávají formát 1 a `coreApi: 1`:
původní updater je může po výměně souborů znovu číst svými již načtenými třídami.
Nejde o podporu starého PHP API funkčních modulů; ty loader přijímá pouze s API 3.
Podepsaný updater rekonstruuje schémata z ověřených descriptorů a migračních
souborů, nikoli z providerů již načtených v PHP. Publikované formáty descriptorů,
ID streamů, verze a checksumy se nemění.

Aktivace přijímá pouze ID modulů a doplňuje jejich skutečné závislosti.
Pořadí registrace určuje validovaný katalog. Skupiny aktivace neexistují.

Social používá přímo `Posts/PostCreation` a `TextResource`;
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
ani zkratky `/admin/social/bots` a `/admin/social/moderation`; vstup `/admin/social` pro modulové menu zůstává. Nepřepisuje staré modalové fragmenty ani historii. Používej kanonické odkazy
`/admin/social/...`. Jeho `legacyReadRoutes` obsahuje pouze dvě trvalé GET adresy
resolverů odkazů příspěvků a komentářů pod `/api/statuses/.../links/...`, které
jsou uložené v obsahu a feedech. Obecná registrace přesných čtecích adres zůstává.

## File attachments

See the [file capabilities and lazy owner purposes](files.md) for attachment policy, private documents, reference protection and module examples.

## Export definitions

Owners declare lazy `Contributions(exports: [...])` entries using `ExportDefinition`.
Core supplies PDF/CSV/XLSX generation and download/temporary/stored output lifetimes;
see the [export contract and module example](exports.md).
