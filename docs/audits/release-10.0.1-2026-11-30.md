# Vydání 10.0.1 a produkční přechod

Záznam z 30. listopadu 2026 navazuje na [vyhodnocení 10.0.0](release-10.0.0-2026-11-30.md).

- [Bridge 9.3.1](https://github.com/hybernia1/TinyCat/releases/tag/v9.3.1):
  commit `f3e2d9ba6eead52dbf018225a8f2d11cb242d6d8`, tři aktualizační soubory.
- [Core 10.0.1](https://github.com/hybernia1/TinyCat/releases/tag/v10.0.1):
  commit `4537488f81cdf516cf2850c7532fba78933ef75f`, šest core souborů a nezměněný
  kompatibilní Social 10.0.0.
- Cílené zdrojové CI prošlo pro oba přesné commity:
  [bridge](https://github.com/hybernia1/TinyCat/actions/runs/46460804349),
  [core](https://github.com/hybernia1/TinyCat/actions/runs/46460797760).
  Jde o vybrané PHP regrese a společné levné kontroly, ne plný preflight.
- Všech deset nahraných souborů bylo staženo zpět a porovnáno SHA-256
  s ověřenými lokálními bajty. Finální core update/install artefakty prošly
  podpisem, inventářem, routami a čerstvou MySQL instalací. Finální podepsaný
  core update prošel z dokončeného bridge s aktivním publikovaným Socialem,
  původními PHP třídami načtenými v paměti, výměnou modulu a dílčími rollbacky.
  Nezměněný bridge používá dříve ověřené artefakty včetně vstupu z 9.0.5.

SHA-256 finálního core update ZIPu:
`11983d582d7400e9c3087cb62c6f2e4be719bc843babed3b8b304d02f1b64e97`.
Bridge update ZIP:
`5a9a47e5dd4e1aa8d1f37ec19a72fd99a76a13a2db36894ed74498e889a398c0`.

## Produkce

Apokalypsa.net přešla standardním CLI updaterem přes 9.3.1 na 10.0.1 a následně
standardním module installerem na Social 10.0.0. Social zůstal uložený jako aktivní;
po výměně kompatibilního balíčku se obnovil jeho provoz. Schéma je připravené,
poslední deployment je `complete` a údržba vypnutá. Journal ani doménová data
nebyly ručně přepisovány.

Před přechodem vznikla úplná záloha mimo veřejný adresář: aplikace, konfigurace,
storage, uploads a konzistentní SQL snapshot s indexem. Databáze byla skutečně
obnovena do oddělené lokální MySQL databáze; všech 24 tabulek a 278 942 řádků
odpovídalo snímku. Archiv prošel kontrolou hashů zachycených souborů. Bezprostředně
po přechodu zůstala zachovaná původní data snímku včetně původní historie úloh,
konfigurace a uživatelské soubory. Novější provozní záznamy plánovače byly povolené
podle ověřené hranice ID snímku. Assety odpovídaly skutečnému runtime výběru.

HTTP a browserová kontrola ověřila homepage, přihlášení, veřejný příspěvek,
autora, tag, RSS a českou homepage. Anonymní `/admin` správně přesměroval na login.
Odkazované klientské soubory byly dostupné a čerstvý browser načetl 10.0.1
bez JavaScriptové výjimky. Přihlášené administrační zápisy nebyly ručně zkoušeny.

## Poznatky z nasazení

První záloha byla korektní, ale během jejího ověřování mezitím proběhl botí
import. Předběžná kontrola přechod zastavila ještě před změnou aplikace.
Čerstvý snímek se proto ověřoval při stále drženém deployment admission a údržbě.

Po uvolnění zámku přibývaly běžné řádky `scheduler_runs` se stavem `not_due`.
Kontrola živého webu proto ověřila přesně všechny původní řádky do hranice snímku
a povolila nové provozní záznamy. Soubor `storage/deployment.json` se kontroloval
strukturovaně: změna verze patří k aktualizaci, uložená aktivace musí zůstat.
Původní příliš široká byte kontrola tohoto souboru zastavila postup po úspěšném
bridge; po ověření příčiny přechod pokračoval. Šlo o opravy provozní kontroly,
runtime ani vydané artefakty se při nasazení neměnily.

Nové tagy spustily automatické úplné CI nad stejnými již ověřenými commity.
Tyto duplicitní běhy byly zrušeny; platí výše odkazované cílené CI a samostatné
ověření finálních podepsaných souborů. Nový plný preflight ani celá frontendová
sada se kvůli tagu neopakovaly.

Soukromé logy, hashe, HTTP výsledky a pokyny k úplné obnově jsou v
`.work/releases/release-10.0.1/`. Obsah produkční zálohy ani přístupové údaje
nejsou součástí repozitáře nebo publikovaných souborů. Standardní rollback dál
obnovuje pouze poslední operaci; celá posloupnost se vrací z úplné zálohy.
