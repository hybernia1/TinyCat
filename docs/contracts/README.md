# Kontrakty TinyCat

Závazná pravidla současné implementace. Začni [autoritou core](core-application-contract.md),
potom vyber kontrakt podle měněného chování. Praktické příklady rozhraní jsou
v [referenci API](../reference/api.md) a [referenci komponent](../reference/component-catalog.md);
postup vytvoření modulu v [manuálu autora](../development/module-authoring.md).

## Architektura a transport

| Oblast | Kontrakt |
| --- | --- |
| Společná autorita, HTTP, validace a klientský lifecycle | [Core](core-application-contract.md) |
| Registrace, vlastnictví, namespace, schémata a příspěvky | [Funkční moduly](module-contract.md) |
| Veřejná dostupnost, prezentační plochy a výběr assetů | [Veřejné povrchy](public-surface.md) |
| Očekávaná odmítnutí, technické chyby a diagnostika | [Zpracování chyb](error-handling.md) |

## Prezentace a interakce

| Oblast | Kontrakt |
| --- | --- |
| Komponenty, styly, tokeny, přístupnost a formuláře | [UI konvence](ui-conventions.md) |
| Administrační seznamy, editory a dashboardy | [Administrace](admin-ui-conventions.md) |
| Resource loadery, koncepty, historie a zavírání | [Modaly](modal-contract.md) |
| Ukotvené nabídky, filtry, našeptávání a fokus | [Popovery](popover-contract.md) |
| Katalogy, parametry, plurály a klientské závislosti | [Překlady](translations.md) |

## Data a životní cyklus

| Oblast | Kontrakt |
| --- | --- |
| Příprava sociálního textu, import a atomické zápisy | [Text příspěvků](post-text-contract.md) |
| Viditelnost, omezený výběr, stabilní kurzory a měření | [Výběr dat](query-selection-standard.md) |
| Typy událostí, schránka a zachování historie | [Notifikace](notifications.md) |
| Uploady, reference, transakce a obnova souborů | [Soubory](files.md) |
| Strukturované PDF/CSV/XLSX a životnost výstupů | [Exporty](exports.md) |

## Jak kontrakty používat

Detailní kontrakt určuje pravidla své oblasti; souhrn v jiném dokumentu jej
nenahrazuje. Společné UI konvence doplňuje administrace pravidly konkrétních
povrchů. Modalový a popoverový lifecycle má vždy svůj jediný společný mechanismus.
Autorizace, CSRF, vlastnictví dat a viditelnost se uplatňují i při použití
sdílených rendererů a klientských helperů.

Cesty `App/Modules/<Name>/` označují instalaci a runtime. Kanonické zdroje
referenčních modulů v tomto repozitáři upravuj v `modules/<Name>/`, viz
[kontrakt modulu](module-contract.md).

Kompatibilitní pravidla a neměnnost publikovaných migrací platí i tam, kde
odkazují na starší vydání. Podporované přechody určuje [návod aktualizací](../operations/updates.md).
Popis publikovaného převodu není pokyn opakovat jej při registraci nebo běžném
requestu. [Historické audity](../audits/README.md) a [staré plány](../plans/README.md)
jsou oddělené od platných kontraktů.

Při změně chování aktualizuj příslušný kontrakt a jeho regresní scénáře společně.
Konkrétní povinné UI regrese jsou uvedené v modalovém a popoverovém kontraktu.
Rozsah běhu vybírej podle [pravidel ověření](../../AGENTS.md#ověření): čistá
textová oprava vyžaduje diff, věcnou kontrolu a odkazy, nikoli aplikační preflight.
