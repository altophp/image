# Changelog

## Unreleased

- Return encoded strings from drivers and `Image::bytes()`, ordered byte strings from `ImageSet::bytes()`, and paths from stores. `save()` now returns `void`; remove `Result` and `render()`.
- Compose shaping operations in call order and preserve driver identity in cache signatures.
- Bound source reads, enforce encoding byte ceilings, and hold store locks through cache rechecks and publication.
- Negotiate ICC preservation against source metadata, reject failed ICC conversion, and remove the unsupported copyright-only metadata policy.
- Preserve per-pixel overlay transparency when applying opacity with GD and Imagick.
- Move internal test support out of the distributed source tree.
- Run on 32-bit PHP builds, such as WebAssembly ones: color constants and parsed colors stay integers. Add `Color::BLACK` and `Color::WHITE`.
- Decode a shrunk JPEG at the size the plan projected with ImageMagick 7.1.2 and later, and read the file in full when a decoder picks another size.
- Spell color the American way throughout, as GD, Imagick and CSS do: `Colour` is now `Color`, `convertColourProfile()` and `keepColourProfile()` are `convertColorProfile()` and `keepColorProfile()`, `MetadataPolicy::ColourProfile` is `MetadataPolicy::ColorProfile`, `Metadata::$colourSpace` is `$colorSpace`, and `DominantColors` results carry a `color` key.
- Add `VipsDriver` (`libvips` via `ext-ffi` and `jcupitt/vips`), auto-detected after Imagick and before GD.
- Reuse transformed rasters, focus scores, and file-path reads across `ImageSet` outputs in the GD and Imagick drivers, and skip redundant frame probing for non-animated formats.

Notable user-visible changes are documented here from the first public release.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.8.0] - 2026-09-24

### Added

- Infer the output format from a recognised `save()` path extension when no
  format was selected explicitly.
- Expand the custom-driver conformance corpus with progressive, grayscale,
  CMYK, colour-profile, device-EXIF, interlaced and animated fixtures.

### Changed

- Preserve embedded ICC colour profiles by default while continuing to strip
  EXIF, IPTC and XMP metadata.
- Transform animated images frame by frame with Imagick when the output format
  supports animation.
- Move the `contain()` background argument after ratio, gravity and scaling.
  Calls that passed a background positionally must use the named `background`
  argument or the new sixth position.
- Reject recognised `save()` extensions that conflict with an explicitly
  selected output format.

## [0.7.0] - 2026-09-21

### Added

- Initial release.

[0.8.0]: https://github.com/altophp/image/releases/tag/v0.8.0
[0.7.0]: https://github.com/altophp/image/releases/tag/v0.7.0
