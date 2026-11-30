# Import feedů

Současný Social modul umožňuje správcům připojit RSS, Atom a JSON Feed zdroje k botím
účtům. Náhled zdroje nepřidává publikace, nezaznamenává GUID ani nemění plán.
Plánovaný i ruční import používá společný runner Core/Tasks a úlohu `feeds`.
Zdroje mají vlastní interval kontroly a interval publikování; průběh a chyby
jsou dostupné v administraci a historii úloh.

Úspěšný zápis statusu a jeho GUID je atomický. Odmítnutá položka ani technická
chyba GUID nespotřebuje. Přílohy a odkazová metadata se připravují před zápisem;
síťové požadavky podléhají společným kontrolám. Podrobnosti plánování a příklady
spouštění jsou v [README](../../README.md#bots).

Core/Feeds obsahuje parser vstupních formátů. Parser vrací text
a původní HTML (`description_html`, `content_html`) bez redakčního čištění.
Pole HTML jsou nedůvěryhodná data, nikoli připravený obsah pro přímé vykreslení.
Social/Bots vlastní importní průchod, stav zdrojů, WordPress obohacování
a převod anotace do textu příspěvku. Kategorie parser vrací jako data;
na hashtagy je převádí až Social.

## Šablony a přílohy

Zdroj může z webové adresy objevit nabízené feedy. Náhled používá stejnou
přípravu textu jako import, ale nezapisuje publikace, tagy, odkazy, GUID ani
plán zdroje. Obrázky v náhledu zůstávají vzdálené; WordPress obohacení může
použít technickou metadata cache.

Pro obrázkovou přílohu přidej do šablony výslovně `{{image}}`. Skutečný import
ji stahuje přes běžná pravidla souborů; bez tohoto tokenu nezačne přílohy
automaticky přidávat. Feedový obrázek má přednost před ověřeným WordPress
REST obohacením. YouTube thumbnail se jako příloha nestahuje, viz
[YouTube náhledy](youtube-thumbnails.md).

Publikační fronta je samostatná pro každý zdroj. Změna intervalu publikování
ovlivní další importy, nikoli již naplánované příspěvky. Smazání zdroje zachová
jeho publikace. Položka se přeskočí také tehdy, pokud její normalizovanou adresu
článku již odkazuje jiný příspěvek stejného bota, včetně čekajícího příspěvku
nebo položky jiného zdroje. Změněný GUID proto sám o sobě neumožní opakování.

Při ručním nasazení použij odpovídající Core i Social a sestavené assety.
Nasazení samostatné aplikace `feeds/` je oddělené; updater TinyCatu ji nespravuje.
Podrobnosti jejího provozu jsou v [README aplikace feeds](../../feeds/README.md).
