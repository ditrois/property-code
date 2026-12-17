# Third-party notices for the generic application slice

First-party generic code in this public slice is MIT licensed. Third-party code and assets retain their original licenses below; no private operating source is included. It contains synthetic fixtures and does not vendor Composer or npm dependency directories in its source snapshot. Dependencies are resolved from the locked public packages.

- Filament `v4.17.5`: MIT. See `notices/filament-4.17.5.txt`, the license from the exact upstream tag.
- Inter: SIL Open Font License 1.1. See `notices/inter-ofl.txt`, including the Inter project copyright notice, for the fonts that Filament generates locally. This does not approve any legacy font bytes in the operating checkout.
- GLightbox and Axios: see the exact versioned notices copied from the verified npm package installations into `notices/`. These packages can contribute code to the generated frontend assets.
- Tailwind CSS, Rolldown and Vite: exact locked notices are in `notices/`, including Rolldown's third-party notice. These cover the build inputs to the generated CSS and JS runtime. The package does not contain the compiler binaries.
- Arimo Bold 1.23: digitized data copyright (c) 2010-2012 Google Corporation; Steve Matteson / Monotype Imaging Inc. Apache License 2.0. The exact historical font and companion license match Google Fonts commit `89ade4fa7b7663aec69d3202d2eefd928e78c467`, blobs `5acaecda55779452393155416c7ebf953f9a7b03` and `d645695673349e3947e8e5ae42332d0ac3164cd7`. See `resources/fonts/Arimo-LICENSE.txt`. This is not a relicensing of the font under the license of a later variable-font release.
- No legacy favicon, stock audio, or product photos are bundled in this slice. The only application static illustration is the new local SVG.

This notice applies only to the generic synthetic slice. It does not grant rights to private policies, source, data or unbundled media, and it does not describe the complete operating website.
