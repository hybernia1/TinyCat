# Vydání 10.0.0: průběh a podklady k vyhodnocení

Stav k 30. listopadu 2026 po publikaci. Jde o pozorování skutečného vydání,
nikoli schválený plán dalšího refaktoru release nástrojů.

## Výsledek

- [Stabilní release 10.0.0](https://github.com/hybernia1/TinyCat/releases/tag/v10.0.0).
- Release commit: `842486cb05842299acb3f806ec258b9c1be0447e`.
- [Úspěšné cílené Linux CI](https://github.com/hybernia1/TinyCat/actions/runs/46449100657)
  pro tento přesný commit. Devět PHP skupin a společné levné zdrojové kontroly;
  nejde o plný preflight ani celou frontendovou sadu.
- Sedm distribučních souborů: core update/install ZIPy, jejich JSON/SIG a Social ZIP.
  Po publikaci byly všechny stažené zpět a porovnané SHA-256 s ověřenými lokálními
  bajty. Social současně odpovídá podepsanému katalogu i zdrojovým souborům.
- Core update SHA-256:
  `843570d6aa7dc119c7d6de23f154d4206f31ec860c429c9d149d997ccea49d1a`.
- Social ZIP SHA-256:
  `6c9d142b4efb0d5e1e6630f758c03789c0b0bc1fe71aafeb96a482eba28977ba`.
- Živá vývojová instalace nebyla reinstalována ani aktualizována release ZIPem.
  Instalační, aktualizační a rollback scénáře používaly vlastní dočasné databáze
  na existující MySQL službě a oddělené aplikační stromy.

## Důležité nálezy

### 1. Běžný rollback není zásobník operací

Bylo prokázáno, že `Manager::rollback` dovoluje obnovit pouze poslední operaci,
a to i poté, co už byla vrácena. Posloupnost „core update → module update →
aktivace“ proto nelze vrátit pouhým procházením starších backup ID v opačném
pořadí. První pokus o takový rehearsal selhal na této existující ochraně.

Ochrana nebyla oslabena a journal nebyl ručně upraven. Rehearsal nyní nejprve
ověří update/rollback core, poté přechod zopakuje a samostatně zkouší rollback
nahrazení modulu před další aktivací a rollback samotné aktivace.
[Návod pro 10.0.0](../operations/updates.md#upgrading-to-1000) výslovně požaduje
ověřenou úplnou zálohu aplikace a DB pro návrat celé vícekrokové posloupnosti.

**K vyhodnocení:** společný plán aktualizace core a nezávislých balíčků pod
jedním journalem, nebo jednoznačný a ověřený postup celkové obnovy. Samostatné
vlastnictví modulů musí zůstat zachované. Úspěšné dílčí rollbacky nesmějí být
vydávané za důkaz automatického návratu celé posloupnosti.

### 2. Aktuální fixture nenahrazuje publikovanou kombinaci verzí

Zdrojové lifecycle fixture používají současné implementace s testovacími
verzemi. Prošly, ale skutečný Core 9.3.0 se Socialem 9.2.0 odhalil chybu:
při nahrazování modulu se nový core pokoušel znovu načíst jeho starý manifest.

Oprava v [ModulePackage](../../App/Core/Modules/ModulePackage.php) vyřazuje
nahrazovaného vlastníka před načítáním ostatních dostupných definic. Nový
balíček se dál plně ověřuje. Starý formát nebyl vrácen do runtime.
Existující [release rehearsal](../../tools/release/release-update-rehearsal.php)
dostal párové volby `--baseline-module` a `--module-update`, nikoli nový runner.

**K vyhodnocení:** držet skutečnou publikovanou kombinaci jako explicitní
regresi při změně modulových kontraktů; neslučovat její účel s generickou fixture.

### 3. Místní náklady se výrazně liší od Linux CI

| Kontrola | Prostředí | Naměřeno |
| --- | --- | ---: |
| Modulový lifecycle před opravou nahrazování | Windows, PHP 8.4.12 | 352,281 s |
| Tentýž zdrojový lifecycle po opravě | Windows, PHP 8.4.12 | 363,003 s |
| Tentýž lifecycle v cíleném CI | Linux, PHP 8.4.28 | 43,116 s |
| Celá cílená zdrojová kontrola v CI, včetně lifecycle | Linux | 73,598 s |
| Finální update artifact preflight | Windows | 43,552 s |
| Finální install artifact preflight | Windows | 42,635 s |
| Publikovaný pár Core 9.3.0 / Social 9.2.0 → 10.0.0 | Windows | 156,726 s |
| Přímý core update z dokončené 9.0.5 a rollback | Windows | 62,821 s |

Jde o jednotlivá měření, nikoli kontrolovaný benchmark. Liší se OS, PHP,
databázové prostředí, hardware i spouštění procesů. Čas rodiče zahrnuje potomky;
řádky se nesčítají do celkového času vydání. Opakování místního lifecycle mělo
konkrétní důvod: změnil se společný mechanismus nahrazování modulu.

**K vyhodnocení:** určit, kolik stojí jednotlivé worker starty a sestavení
na Windows, a vhodně využívat CI stejného commitu. Samotný rozdíl časů není
důvodem vynechat potřebné scénáře ani důkazem úspory po změně kódu.

### 4. Některé kroky se překrývají nebo běží bez využití

- `artifact-preflight.php` interně volá `verify-update.php`. Při finálním
  sestavení nebyl samostatný verifier zbytečně opakován nad stejnými bajty.
  Instalační a aktualizační manifest se přesto ověřují odděleně.
- Linux CI instalovalo WebKit tooling (1 s), systémové závislosti (67 s)
  a browser (2 s), přestože zvolených devět PHP skupin browser nespouštělo.
  **K vyhodnocení:** podmínit přípravu prostředí skutečnými konzumenty.
- Automatický push spustil plnou kontrolu; cílený workflow dispatch ji nahradil
  přes stávající concurrency pravidlo. Účet směl pushnout i před očekávaným
  statusem, takže úspěšný push nebyl považován za důkaz zeleného CI.
- CI artifact zahrnuje i záměrně neúspěšné reporty fixture testu plánovače
  testů. Rozhodující je hlavní report správného commitu a rozsahu, nikoli
  naivní součet všech nalezených `report.json`.

### 5. Vazba balíčku, katalogu a podpisu vyžaduje ruční koordinaci

Social ZIP musí být zmrazený před zápisem jeho hashe a velikosti do katalogu.
Katalog se podepisuje nad přesnými bajty. Na Windows zápis přes Python
`write_text` vytvořil CRLF v souboru záměrně označeném v Gitu jako `-text`;
před commitem byl normalizován na LF a znovu podepsán a ověřen připnutým klíčem.

Modulový ZIP vznikl před release commitem; následně byla ověřena shoda každého
jeho souboru se zmrazenými zdroji. Core update/install vznikly z čistého commitu.
**K vyhodnocení:** koordinovat zmrazení výstupů, katalog a podpisy v existujících
nástrojích, aby nebylo snadné přestavět ZIP po podpisu katalogu. Ověřit také
determinismus časů ZIP položek modulového builderu, který nepoužívá stejnou
časovou přípravu jako core builder.

### 6. Chyby orchestrace je nutné oddělit od chyb nástrojů

Průběh prodloužily i chyby agenta: neplatná workspace kategorie s tečkami,
Python překlep a citlivé uvozování `php -r` přes PowerShell. V nehlídané sekvenci
příkazů navíc pozdější úspěch zakryl návratový kód předchozího selhání.
Tyto prodlevy nejsou regresí repository runnerů. Povinné závislé kroky musí
kontrolovat návratové kódy jednotlivě; složitější PHP ověření bylo přesunuto
do pracovního souboru místo dalšího vrstvení shellových escape sekvencí.

Samotný rehearsal původně po chybě workeru pokračoval do JSON parsování a přidal
obecné „Syntax error“. Nové závislé fáze nyní končí hned s původní příčinou.

## Evidence a meze ověření

- Místní release kontroly: `.work/tests/runs/20261130-143829-080d4cbcf8/report.json`.
- Lifecycle po opravě: `.work/tests/runs/20261130-145551-3152cb3e88/report.json`.
- [Cílené CI](https://github.com/hybernia1/TinyCat/actions/runs/46449100657).
- Pracovní log, časování, stažené CI reporty a kontrolní součty publikovaných
  souborů jsou v `.work/releases/release-10.0.0/`; nejsou součástí distribuce.
- Místně nebyla dostupná jedna symlinková fixture. Linuxová kontrola
  modulového katalogu prošla. Report hlavního CI má prázdné
  `source_changes_during_run`.
- Dotčené nativní frontendové regrese prošly během implementace. Toto vydání
  netvrdí nový plný preflight ani úplný průchod všech frontendových scénářů.

## Produkční incident po publikaci

Na apokalypsa.net začal 30. listopadu 2026 v 16:25:47 CET přechod z 9.3.0
na 10.0.0 s aktivním starým Socialem. Nový asset worker odmítl jeho manifest
chybou `Unsupported module format or core API`; operace zůstala ve stavu
`failed`. Šlo o skutečný neúspěšný přechod po výměně souborů, nikoli o chybu
stahování nebo chybějící feed. Starší chyby v dodaném debug logu byly jiné incidenty.

Standardní privátní rescue konzole spuštěná přes PHP 8.4 obnovila zaznamenanou
zálohu. Následný stav potvrdil Core 9.3.0, nainstalovaný a aktivní Social,
vypnutou údržbu a journal `rolled_back`. Veřejná stránka i vstup do administrace
vrátily HTTP 200. Nebyla provedena ruční změna journalu ani mazání dat.
Nový pokus o major update nebyl součástí obnovy.

Úspěšný rehearsal ověřil dokumentovanou posloupnost s předchozí deaktivací,
ne bezpečné odmítnutí běžného update s aktivním starým modulem. To je podstatná
mezera: potřebná podmínka je pouze v dokumentaci a běžný updater pustí instalaci
do předvídatelného selhání až po změně souborů. Při vyhodnocení je nutné řešit
kontrolu kompatibility před první změnou a regresi tohoto skutečného scénáře.
Obnova dostupnosti webu nedokládá funkčnost všech přihlášených operací.

Další vyhodnocení má začít omezením obnovy celé posloupnosti a měřenými náklady,
ne automatickým přidáním další univerzální vrstvy nebo plošným vyřazením testů.

## Lokální oprava po incidentu: 9.3.1 a 10.0.1

Vydání 10.0.0 nebylo dostatečně ověřené pro běžně nabízenou aktualizaci
s aktivním starým modulem. Původní pozitivní rehearsal předem deaktivoval Social;
zelený výsledek dokládal pouze tuto explicitní cestu. Příčina selhání patří
do kompatibility aktualizačního postupu, ne mezi chyby provozovatele webu.

### Provedené změny

- [AssetCompiler](../../App/Core/Support/AssetCompiler.php) ověřuje dostupnost
  vybraných modulů až v čerstvém workeru podle právě nainstalovaných zdrojů.
  [Deployment](../../App/Core/Modules/Deployment.php) předává původní výběr;
  odpadla jeho redundantní kontrola ve starém rodičovském procesu. Runtime
  i assety používají společné pozastavení nekompatibilních vlastníků a závislostí.
  Uložená aktivace, evidence balíčků a data zůstávají zachované.
- Oprava již načtenou původní PHP třídu nezmění. Oddělená větev
  `fix/9.3-module-transition`, commit `f3e2d9ba6eead52dbf018225a8f2d11cb242d6d8`,
  připravuje minimální 9.3.1 z původní 9.3.0: worker, verzi a changelog.
  Historický kontrakt zůstává v této údržbové větvi. Současný core dál striktně
  odmítá staré manifesty; nepřibyla mu nová kompatibilní třída ani parser.
- Kandidát 10.0.1 má podepsané minimum 9.3.1. Původní updater 9.3.0 tuto
  podmínku skutečně vynutil před výměnou souborů, změnou databáze, aktivace
  či journalu. Bridge se musí dokončit v samostatném požadavku/procesu.
- Aktualizace kompatibilního balíčku obnoví uloženou aktivaci. Pro původně
  aktivní Social odpadá samostatné zapínání po výměně; původně vypnuté moduly
  zůstávají vypnuté. Existující publikovaný Social 10.0.0 je kompatibilní
  s opraveným core. Dokončená 10.0.0 se aktualizuje přímo bez downgradu na bridge.
- Existující [rehearsal](../../tools/release/release-update-rehearsal.php) dostal
  `--baseline-module-active` a `--reject-artifact`. Ověřuje aktivní publikovaný
  modul, odmítnutí nepodporovaného podepsaného skoku a shodu assetů s runtime
  po výměně. Při selhání uchová původní chybu a ověří standardní rescue obnovu.
- [Provozní postup](../operations/updates.md) rozlišuje workaround pro neměnnou
  10.0.0 od připraveného bridge. Odstraněny byly dva duplicitní příkazy
  `verify-update.php`, které už spouští `artifact-preflight.php`, a chybná rada
  vracet více balíčků postupným procházením starých backup ID.
  [Pokyny pro práci](../../AGENTS.md) zachycují nutnost testovat původní načtený
  asset compiler a aktivní publikovaný modul.

### Konkrétní ověření kandidátů

| Scénář | Výsledek | Soukromý pracovní log |
| --- | --- | --- |
| Původní 9.3.0 / aktivní Social 9.2.0 → nezměněná publikovaná 10.0.0 | Očekávaná chyba formátu reprodukována; rescue obnovilo přesné soubory, DB a aktivaci a vypnulo údržbu | `published-10.0.0-active-reproduction.log` |
| Původní 9.3.0 / aktivní Social 9.2.0 odmítne podepsanou 10.0.1, pak přijme bridge a vrátí přesné soubory i DB rollbackem | Prošel; 120,185 s za celý rehearsal | `bridge-from-9.3.0.log` |
| Dokončená 9.3.1 / aktivní Social 9.2.0 → 10.0.1 → publikovaný Social 10.0.0, načtený původní compiler, zachovaná aktivace a dílčí rollbacky | Prošel; 158,016 s za celý rehearsal | `core-from-bridge.log` |
| Dokončená 9.0.5 → 9.3.1 a přesný rollback | Prošel | `bridge-from-9.0.5.log` |
| Publikovaná 10.0.0 / aktivní Social 10.0.0 → 10.0.1 a přesný rollback | Prošel | `core-from-10.0.0.log` |
| Podpis, inventář, routy a čerstvá MySQL instalace core 10.0.1 update/install artefaktů | Oba prošly | `core-update-artifact.log`, `core-install-artifact.log` |
| Totéž pro 9.3.1 update, nástrojem z jeho vlastních zdrojů | Prošlo | `bridge-update-artifact-own-source.log` |

Logy a podepsané kandidáty uchovává `.work/releases/module-transition/`.
Reprodukce původního incidentu je záporný test: publikovaná 10.0.0 očekávaně
selhala a rehearsal vrátil chybu s původní příčinou. Samostatně bylo ověřeno,
že předtím dokončil přesnou standardní rescue obnovu. Tento očekávaný výsledek
se nezapočítává mezi úspěšné aktualizace kandidátů 9.3.1 a 10.0.1.
SHA-256 ověřeného 9.3.1 update ZIPu:
`5a9a47e5dd4e1aa8d1f37ec19a72fd99a76a13a2db36894ed74498e889a398c0`.
SHA-256 ověřeného 10.0.1 update ZIPu:
`260c1e1a6f7476877efc55a9a801907cd0b35d04d9eec5a770aa6d53aecf06bd`.

Zdrojové regrese dostupnosti modulů a podepsaného lifecycle prošly v reportu
`.work/tests/runs/20261130-153943-ce747d85f1/report.json` (150,014 s a 346,119 s).
Runtime soubory se při něm neměnily. Report zaznamenává souběžné úpravy
provozní dokumentace, nástrojového README a rehearsal nástroje; nejde o úplný
finální preflight. Rehearsal byl následně samostatně ověřen na uvedených
podepsaných artefaktech, včetně explicitně načteného původního compileru.
Prošly také PHP lint, styl, PHPStan, UI kontrakty a asset report. Po synchronizaci
obou runtime souborů se přehled úloh na stávajícím Laragonu normálně načetl.

Cílené frontendové scénáře `modules.cjs` a `client-assets.cjs` prošly
v `.work/tests/runs/20261130-160642-31cf7cb9dd/report.json` (4,782 s a 28,059 s).
Ověřují stav požadavků, doménové renderery a načítání veřejných/administračních
assetů včetně minifikovaných variant. Jde o jejich existující VM kontroly;
nové nativní Playwright scénáře nebyly spuštěny. Lokální web nemá nainstalovaný
Social, jeho přihlášené obrazovky nebyly ručně proklikány.

První pokus o kontrolu 9.3.1 artefaktu byl omylem spuštěn nástrojem ze zdrojů
10.0.1. Ten správně odmítl nesoulad verze a minima. Korektní kontrola z vlastní
9.3.1 větve následně prošla nad nezměněnými bajty. Tato chyba orchestrace není
selháním kompatibility bridge; historické artefakty se kontrolují nástroji
odpovídajících zdrojů, bez oslabování jejich pojistek.

První frontendový pokus po zvýšení verze selhal na starém zdrojovém asset buildu
pro 10.0.0. Standardní `php tools/assets/compile-assets.php --publish` připravil
10.0.1 a cílené scénáře následně prošly. Podepsané kandidáty měly vlastní správné
assety a nezměnily se. Při změně release verze je třeba před samostatným během
frontendového runneru obnovit tento vývojový vstup; asset report kompiluje pro
kontrolu a sám jej nepublikuje.

### Stav a zbývající hranice

Kandidáti jsou lokální, žádný nový release ani produkční update nebyl proveden.
Současný core kandidát byl sestaven z pracovních zdrojů s `--allow-dirty`;
publikace vyžaduje čistý finální commit a kontroly konkrétních finálních bajtů
podle release postupu. Instalační varianta bridge není určena k publikaci v tomto
kroku a nebyla samostatně ověřována. Produkce zůstává po obnově na 9.3.0.

Přechod stále tvoří samostatné deployment operace: mezi změnou core a výměnou
modulu jsou jeho funkce dočasně nedostupné. Pro celkový návrat je nutná ověřená
úplná záloha. Ochrana poslední operace zůstala zachovaná. Nový úplný preflight,
celá frontendová sada ani vzdálené CI opravy nebyly součástí tohoto lokálního
ověření. Podmíněná instalace browserových závislostí v CI zůstává návrhem
k dalšímu vyhodnocení; naměřenou úsporu její změny tento audit netvrdí.
