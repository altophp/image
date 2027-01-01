# Changelog

Notable user-visible changes are documented here from the first public release.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.9.1] - 2027-01-01

### Fixed

- Keep JPEG quality when switching to WebP. Drop incompatible settings
  when changing formats, including in `formats()`.
- Preserve the aspect ratio in resize strings with a missing width or
  height. `cover=x240,r:1.5` and `cover=x240` now have distinct cache keys.
- Apply `Limits::$failOn` when Vips reads source images and overlays.
- Preserve pixels in lossless WebP, AVIF and JPEG XL output. Lossless AVIF
  and JPEG XL require a Vips installation with the corresponding encoder.
- List valid gravity values for crops and resizes, and explain why a driver
  cannot process a request.

### Upgrade

- If you cached resizes with an explicit ratio and only one dimension,
  clear the affected derivatives once. Requests without a ratio can still
  reuse an image stored under the old shared key.

## [0.9.0] - 2026-12-29

### Added

- Process images with `VipsDriver` using libvips, `ext-ffi` and `jcupitt/vips`.
  Automatic driver selection tries Imagick, then Vips, then GD.
- Get encoded strings in request order with `ImageSet::bytes()`. Use
  `Image::format()` to read the output format without computing dimensions.
- Add `Color::BLACK` and `Color::WHITE`.

### Changed

- GD and Imagick reuse transformed pixels, focus scores and file reads across
  outputs in an `ImageSet`. Each rendered result reports its own approximations.
- Cache trimmed images and `escape()` outputs with an explicit identity in both
  stores. Cache hits return paths without reading the derivative.
- Require `symfony/deprecation-contracts` 3.x to report deprecated calls,
  named arguments and property reads.
- `Image::save()` returns `void`, `Image::store()` returns a path and
  `ImageSet::store()` returns a list of paths. `render()` returns results
  with diagnostics and dimensions, while `bytes()` returns encoded output.
- Driver `process()` implementations return a list of encoded strings.
  `canEncode()` accepts optional source metadata. Store methods `ensureOne()`
  and `ensureMany()` return a path and a list of paths respectively.
- PHP serialization uses the new property and enum case names for
  `Metadata`, `Tint` and `MetadataPolicy::ColorProfile`.

### Removed

- Remove `MetadataPolicy::Copyright` and `Transform::reshape()`.
- Move the test helpers out of the distributed source tree.

### Deprecated

- British spelling aliases will be removed in 1.0. Use `Color`,
  `convertColorProfile()`, `keepColorProfile()` and `MetadataPolicy::ColorProfile`.
  The enum backing value remains `profile`.
- Use `colorSpace` for `Metadata` and `Metadata::with()`, and `color` for
  `tint()` and `Tint`. Old named arguments and property reads emit deprecations.
  JSON and `get_object_vars()` expose the new property names.
- Read `color` in `DominantColors` results. The deprecated `colour` key is also
  present until 1.0, including in JSON.

### Fixed

- Apply shaping operations in call order and include the driver in cache
  signatures. Hold store locks through cache checks and publication.
- Bound source reads, validate BMP raster sizes and enforce frame, allocation
  and encoded byte limits during processing.
- Read TIFF dimensions and orientation when the first directory follows the
  pixel data. Decode shrunk JPEGs at the projected size on ImageMagick 7.1.2
  and later.
- Match ICC preservation to source metadata, reject failed ICC conversions
  and apply required metadata filtering before passing through source bytes.
- Preserve overlay transparency in GD and Imagick. Vips uses the top-left
  pixel, including alpha, as the default background for trimming.
- Keep color constants and parsed colors as integers on 32-bit PHP.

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

[0.9.1]: https://github.com/altophp/image/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/altophp/image/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/altophp/image/releases/tag/v0.8.0
[0.7.0]: https://github.com/altophp/image/releases/tag/v0.7.0
