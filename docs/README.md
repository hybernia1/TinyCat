# Dokumentace TinyCat

Aktuální dokumentace je rozdělená podle účelu. Příkazy spouštěj z kořene
repozitáře, pokud konkrétní návod neurčuje jinak.

## Kontrakty

Závazná pravidla pro implementaci a kontrolu změn.
[Tematický rozcestník kontraktů](contracts/README.md) vymezuje jejich působnost
a vztah k referencím, provozním návodům a historickým podkladům:

- [Autorita core pro API, UI a validace](contracts/core-application-contract.md).
- [Funkční moduly](contracts/module-contract.md).
- [Zpracování chyb a diagnostika](contracts/error-handling.md).
- [Veřejný web a výběr assetů](contracts/public-surface.md).
- [UI komponenty a styly](contracts/ui-conventions.md).
- [Administrační seznamy a editory](contracts/admin-ui-conventions.md).
- [Modaly](contracts/modal-contract.md) a [popovery](contracts/popover-contract.md).
- [Text příspěvků](contracts/post-text-contract.md).
- [Výběr a stránkování dat](contracts/query-selection-standard.md).
- [Překlady a katalogy](contracts/translations.md).
- [Notifikace](contracts/notifications.md).
- [Soubory, přílohy a reference](contracts/files.md).
- [Strukturované exporty a životnost výstupů](contracts/exports.md).

## Reference

- [HTTP API](reference/api.md).
- [Zápis komponentových katalogů](reference/component-catalog.md) a [JSON schéma](reference/component-catalog.schema.json).
- [Generovaný inventář UI](reference/ui-inventory.md) a [strojový výstup](reference/ui-inventory.json).

## Vývoj

- [Tvorba modulu — standardní struktura, deklarativní administrace a vývojové příkazy](development/module-authoring.md). Includes Settings field normalization and private storage.
- [Core, vlastnictví modulů a inicializace](development/core-and-modules.md).
- [Moduly a HTTP transport](development/modules.md), v?etn? d?v?ryhodn?ch proxy a p?ipnut? odchoz?ch spojen?.
- [Doménová data](development/domain-storage.md).
- [Sdílené vykreslování a partialy](development/partials.md). Shared document preparation and UI lifecycle.
- [Filesystem storage a pracovní výstupy](development/storage.md).
- [Tvorba veřejných témat](development/themes.md).
- [Lokální instalace a Laragon](development/local-environment.md).
- [Vývojové a release nástroje](../tools/README.md).
- [Testovací sada a prostředí](../tests/README.md).
- [Kanonické zdroje modulů](../modules/README.md).

## Provoz

- [Podepsané aktualizace, vydávání a obnova](operations/updates.md).
- [Instalace a aktivace modulů](operations/module-deployment.md).
- [Runtime diagnostika](operations/debugging.md).
- [Plánování úloh, úklid a site health](operations/scheduled-tasks.md).
- [Feedové importy Socialu](operations/feed-imports.md).
- [Úklid duplicit botích příspěvků](operations/bot-duplicate-cleanup.md).
- [Jednorázová optimalizace odkazů](operations/link-optimization.md).
- [YouTube náhledy a úklid starých obrázků](operations/youtube-thumbnails.md).

## Měření

- [Profilování](performance/profiling.md).
- [Porovnávací benchmark](performance/benchmark.md).

## Historické podklady

- [Audity a výsledky ověření podle témat](audits/README.md).
- [Průběh vydání 10.0.0 a poznatky k release procesu](audits/release-10.0.0-2026-11-30.md).
- [Vydání 10.0.1 a ověřený produkční přechod](audits/release-10.0.1-2026-11-30.md).
- [Původní plány a jejich stav](plans/README.md).
- [Historie vydání](../CHANGELOG.md).

Tyto podklady popisují stav k uvedenému datu. Mohou obsahovat odstraněné
moduly, původní cesty a dřívější rozhodnutí; nejsou návodem pro současný runtime.

## Kam ukládat nové dokumenty

Pravidla patří do `contracts/`, popisy rozhraní do `reference/`, vývojové
postupy do `development/`, provozní návody do `operations/` a opakovatelné
postupy měření do `performance/`. Před založením dokumentu nejprve zvaž
doplnění existujícího návodu. Nový samostatný dokument přidej do rozcestníku.

Otevřený návrh patří do `plans/` a musí uvádět datum a stav. Po dokončení
přenes platná pravidla do odpovídajícího návodu a návrh vyřaď z aktivní práce.
Datované audity a uzavřené reporty v `audits/` se zpětně nepřepisují.

Kontrakty aktualizuj spolu s implementací. Generované inventáře a schémata
neupravuj ručně; UI inventář obnovuje `python tools/assets/ui-inventory.py`.
Pracovní logy a reporty běhů patří do ignorovaného `.work/`, nikoli mezi návody.
Pravidla pro jejich uložení popisuje [storage](development/storage.md#development-outputs).

Distribuční balíčky obsahují pouze `reference/api.md`, `operations/updates.md`
a `operations/module-deployment.md`. Ostatní dokumentace slouží práci se
zdrojovým repozitářem.
