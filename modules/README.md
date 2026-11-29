# TinyCat module catalog

This repository catalog lists reference modules as metadata. It is separate from
`App/Modules`, the runtime module inventory, and does not install, enable, load,
or execute modules. The source path is relative to this directory and identifies
the module manifest in this checkout; it is not a download URL. No release
version, package URL, or checksum is claimed until a real package is published.

Downloaded modules are still installed into `App/Modules/<Name>/`. This catalog
does not change the installer destination or runtime discovery.

Social is the reference module. Its identity and runtime requirements are defined
in its [manifest](../App/Modules/Social/module.json). See the [module deployment
procedure](../docs/operations/module-deployment.md) for supported installation.
