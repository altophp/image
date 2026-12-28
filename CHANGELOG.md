# Changelog

## Unreleased

- Both stores now cache trimmed images and `escape()` outputs with an explicit identity. Use `Image::format()` to read the output format without projecting dimensions.
- Keep `Image::render(): Result` and `ImageSet::render(): list<Result>` for encoded bytes, measured dimensions and diagnostics. Each output reports its own approximations, even when several formats share the same transformed pixels.
- Add `ImageSet::bytes()` for encoded strings in request order. `Image::bytes()` and `ImageSet::bytes()` skip result collection.
- `save()` now returns `void`. `store()` returns a path for one image or a list of paths for a set. Stores no longer read cached files to build results.
- Custom drivers now return encoded strings from `process()` and accept optional source metadata in `canEncode()`. Custom stores return paths from `ensureOne()` and `ensureMany()`.
- Compose shaping operations in call order and preserve driver identity in cache signatures.
- Bound source reads, enforce encoding byte ceilings, and hold store locks through cache rechecks and publication.
- Read dimensions and orientation from classic TIFF files whose first image directory follows the pixel data.
- Negotiate ICC preservation against source metadata, reject failed ICC conversion, and remove the unsupported copyright-only metadata policy.
- Preserve per-pixel overlay transparency when applying opacity with GD and Imagick.
- Move internal test support out of the distributed source tree.
- Run on 32-bit PHP builds, such as WebAssembly ones: color constants and parsed colors stay integers. Add `Color::BLACK` and `Color::WHITE`.
- Decode a shrunk JPEG at the size the plan projected with ImageMagick 7.1.2 and later, and read the file in full when a decoder picks another size.
- The `colour` spelling is deprecated and will be removed in 1.0 across the API, including in array keys. Use `Color`, `convertColorProfile()` and `keepColorProfile()` instead of `Colour`, `convertColourProfile()` and `keepColourProfile()`.
- Use `symfony/deprecation-contracts` to report deprecated method calls, named arguments and property reads on all supported PHP versions.
- Deprecate `MetadataPolicy::ColourProfile` in favor of `MetadataPolicy::ColorProfile`. The backing value remains `profile`. PHP 8.4 and later emit native deprecation notices for this alias and `Colour::TRANSPARENT`.
- Use `colorSpace:` in `Metadata` and `Metadata::with()`, and `color:` in `tint()` and `Tint`. The old named arguments still work and emit deprecation notices. Positional calls are unchanged.
- Reading `Metadata::$colourSpace` or `Tint::$colour` emits a deprecation notice and returns the value of `$colorSpace` or `$color`. The old names still work with `isset()`. Only the new names appear in JSON and `get_object_vars()`.
- Each `DominantColors` result includes both `color` and the deprecated `colour` key, including in JSON.
- Regenerate cached 0.8 objects containing `Metadata`, `Tint` or `MetadataPolicy::ColourProfile` if you use PHP's `serialize()`. It stores property and enum case names.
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
