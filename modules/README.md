# TinyCat module catalog

This directory owns the reference module sources and their download catalog.
[Social](Social/README.md) is the optional reference module. Its manifest, PHP, templates,
translations, assets and immutable migrations live together under `Social/`.
The catalog's source path is relative to this directory; it is not a download URL.

Downloaded modules are installed into `App/Modules/<Name>/`. Runtime discovery
continues to inspect only that directory; browsing this source catalog does not
activate modules or execute their PHP.

The source checkout prepares an ignored development copy explicitly:

```sh
php tools/modules/prepare.php
php tools/release/build-module.php --module=modules/Social --version=X.Y.Z --output=.work/releases/modules
```

Edit the canonical sources here. Preparation refuses to overwrite independently
modified files in the development copy and never operates on an installed
distribution. The canonical test runners and non-core distribution builds prepare
the same copy automatically. A default core build does not require module sources.

`catalog.json` lists only real published packages. A release records its version,
minimum core/PHP, HTTPS URL, exact byte count and SHA-256. `catalog.sig` is an
Ed25519 signature over `tinycat.module-catalog.v1` followed by LF and the exact
JSON bytes. Keep the signing key private, and regenerate the signature after any
catalog edit using `php tools/modules/sign-catalog.php`. Consumers verify this
signature before using any URL and verify the downloaded ZIP before installation.

Social is the reference module. Its identity and runtime requirements are defined
in its [manifest](Social/module.json). See the [module deployment
procedure](../docs/operations/module-deployment.md) for supported installation.
