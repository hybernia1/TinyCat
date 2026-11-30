# Doménová data a čisté core

Core poskytuje identity, bezpečnost a technické mechanismy. Nezakládá univerzální
publikace, komentáře, tagy ani média. CRM nemusí instalovat žádnou z těchto funkcí.
Funkční moduly vlastní celé agregáty včetně tabulek, pravidel a HTTP rozhraní.

## Čerstvé schéma

Samotné core má sedm tabulek:

```text
users, password_reset_tokens, ip_action_limits, settings,
notifications, scheduler_runs, migrations
```

Social přidává šestnáct tabulek:

```text
social_posts, social_post_redirects, social_post_images,
social_terms, social_post_tags, social_links, social_post_links,
social_comments, social_post_likes, social_comment_likes,
user_followers, social_reports,
bot_sources, bot_feed_history, bot_source_runs, bot_source_posts
```

Core se Socialem má 23 tabulek. Zdrojem vlastnictví jsou deklarace `ModuleSchema`
a příslušná `Schema`, nikoli tento přehled.
Společný journal `migrations` rozlišuje `kind = global` a `kind = schema`;
`stream` zachovává původní ID migračního streamu. Globální verze vydání je
v `release_version`, číselné pořadí schématu v `sequence`. Převzaté historické
záznamy mohou mít neznámý `applied_at`;
nové zápisy obsahují skutečný čas. Verze schématu se odvozuje z úplné souvislé
historie `kind = schema`;
nezapisuje se podruhé do `module_installations`. Průběh, selhání a obnova
instalace či aktualizace patří společnému updater journalu a jeho záloze.
HTTP pouze čte historii a ověřuje připravenost tabulek; nic nemigruje.

Před změnou schématu nesmí existovat tabulka `module_installations`. Samotná
verze 9.0.5 nestačí: její updater mohl držet starší PHP třídy v paměti. Přechod
nejprve dokonči explicitním lifecycle původních zdrojů 9.0.5 s databázovým
snapshotem; nekonzistentní stav nejprve obnov. Současné zdroje zbylou tabulku
odmítnou bez změny dat. Publikovaná retirement migrace i journal zůstávají
neměnné; čerstvá databáze její záznam nepotřebuje. Historická ID streamů
nadále vlastní framework a Social, nejsou to aktivační moduly.
Jiné historické tabulky nejsou automaticky určené k odstranění.

Social zachovává místní sloupec
`content_id` a historické `kind = post`, ale jeho FK odkazují na `social_posts`.
Entity různých vlastníků mohou mít totožná číselná ID.
Identitu určuje vlastník a konkrétní endpoint, nikoli globální číselný prostor.

## Sdílené mechanismy

| Core | Co vlastní modul |
| --- | --- |
| `Core/Text`: URL parser a lexikální transformace textu | Publikační politiky, segmenty, limity, zmínky, tagy a historie komentářů |
| `Core/Links`: obecná metadata, klasifikace lokálních URL a aplikace UTM | Poskytovatelé, prezentace, autorizované odchozí odkazy a pravidla URL |
| `Core/Files`: validace a konverze rastru, reference souborů | Cache náhledů, varianty, cesty, přílohy, oprávnění, kvóty a databázové reference |
| `Core/Feeds`: parser vstupních formátů | Průchod importem, zdroj, claim, GUID historie, příprava příloh a vlastní zápis |
| `Core/Ui`: formuláře, dialogy, komponentový renderer, AJAX a prezentace RSS | Editor příspěvku, diskuse, resource, oprávnění, výběr feedu, akce a transportní URL |
| `Core/Database`: transakce a stabilní kurzor | Dotazy, řádkové zámky a cizí klíče vlastní funkce |
| `Core/Discovery`: hledání, sitemap a oEmbed | Viditelnost a kanonická URL svého výsledku |

Publikační soubory v `App/Modules/Social/assets/content/` a komponenty
`publishing.*` vlastní Social, včetně překladů, stylů a explicitních klientských
závislostí. Neznamenají core službu ani modul Publishing. Nový modul nepotřebuje
Social kvůli formulářům či dialogům a nedeklaruje závislost `tinycat.publishing`.

Zápis agregátu a jeho vztahů je atomický. Přílohy se připraví před transakcí,
starý soubor se maže až po commitu. `ProvidesFileReferences` chrání soubor
používaný jiným nainstalovaným vlastníkem, včetně vypnutého modulu. Zachované
cesty `/uploads/status-images/...` jsou kompatibilita existujících médií;
nevytvářej kvůli přejmenování URL jejich zbytečné kopie.

Core Notifications nečte žádnou publikační tabulku. `subject_id` a `payload_json`
nesou neprůhledný předmět a data producenta bez doménového FK na publikaci.
Vlastník dodává typ, význam, hydrataci a úklid; viz
[kontrakt notifikací](../contracts/notifications.md). Smazání účtu zapojuje
i nainstalované vypnuté vlastníky.

## Archivace migrační historie

Současný runtime přijímá dokončenou 9.0.5 a novější bez `module_installations`.
Starší instalace vyžadují podepsané mezikroky podle
[provozního návodu](../operations/updates.md#supported-update-baseline).
Postup nové změny schématu popisuje [manuál autora](module-authoring.md#udržování-migrační-historie).

`SchemaMigration` rozlišuje spustitelný soubor a archivní záznam s původním
checksumem. Archiv tvoří souvislý prefix od verze 1; za ním zůstávají pouze
spustitelné změny. Prefix určuje minimální podporované **schéma vlastníka**,
nezávisle na verzi core nebo zapnutí modulu. Schéma s archivním prefixem musí
mít samostatnou spustitelnou aktuální `fresh` baseline a nesmí používat staré
přebírání nepřiřazených tabulek. Nová instalace nadále zaznamená pokrytí
původní historie fresh schématem; nepředstírá spuštění chybějících souborů.

Podepsaný descriptor formátu 4 používá pro archivní položku explicitní
`file: null` spolu s původním `version`, `id` a `checksum`. Archivní soubor
není ve file inventory a nikdy se nespouští. Instalovaná historie se porovná
s těmito metadaty; původní záznamy a časy se nepřepisují. Formát 3 archivní
položky odmítá. Zbývající PHP a fresh baseline stále podléhají kontrolám
checksumů a vlastnictví. ZIP nezávislého modulu používá pro stejný kontrakt
formát 2 a vyžaduje minimálně checkpoint-aware runtime 6.0.8.

V prvním vydání se publikuje nový čtenář s původními soubory ve formátu 3.
Následující vydání smí odstranit PHP pouze pro ověřený prefix, zvýší minimum
na checkpoint-aware runtime a použije formát 4. Původní podepsané releasy
zůstávají neměnné. Podporované mezikroky jsou výslovné; chybějící převod se
nepřeskočí ani nepřevezme pouze podle existence tabulek. Stejné pravidlo
platí pro nainstalované vypnuté vlastníky a nezávislé modulové ZIPy.

Rollback nadále obnovuje standardní snapshot databáze, zdrojů a aktivace,
včetně PHP souborů odstraněných při archivaci. Nevyžaduje jejich opětovné
spuštění ani změnu původních checksumů.

## Podporované aktualizace

Aktuální runtime neprovádí historické rozdělení společných tabulek ani převody
odstraněných modulů. Nevytvářej kvůli nim nové adaptéry. Původní migrační ID,
checksumy a journal zachovej; převod starší instalace patří původním podepsaným
vydáním. Podmínky baseline a obnovy zbylého `module_installations` výše platí
i pro instalaci se správným číslem verze. Úplnou cestu určuje
[aktualizační postup](../operations/updates.md#supported-update-baseline).
