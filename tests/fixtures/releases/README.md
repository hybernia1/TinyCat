# Signed product-channel fixtures

`product-channel-cases.php` is called by the update package artifact regression.
It prepares isolated signed core and Social packages and launches
`product-channel.php` to check product discovery, update admission and explicit
module handoff. `github-transport.php` supplies fixture responses instead of
external GitHub requests.

Supported-baseline rehearsals use published tags selected by
`tests/release/update-rehearsal.php`. The unused pre-checkpoint bridge archive
has been removed; the original input remains in Git history.
