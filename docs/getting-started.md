# Getting started

Turn one picture into an 800 by 450 WebP hero image, then into three widths
of it for a responsive page. Each snippet continues the same script.

## Open a source

[Install ALTO Image](installation.md) and download the
[sample image](assets/examples/first-source.png) as `first-source.png`.
Save the script below as `thumbnail.php` in the same project directory.
Run `php thumbnail.php` there after each step.

```php
<?php

declare(strict_types=1);

require __DIR__.'/vendor/autoload.php';

use Alto\Image\Image;

$photo = Image::open('first-source.png');

echo $photo->sourceSize()."\n";
```

```text
1200x800
```

The sample is 1200 by 800 pixels. If you use your own image, the sizes
below may differ. The default scaling policy prevents enlargement.

`Image::open()` takes a path and reads nothing yet. Without touching the
pixels, `sourceSize()` reads the size from the file header. A photo whose EXIF
orientation says "rotated" reports its displayed size, and every later step
works on the image as it is displayed.

## Describe the output

Ask for an 800 by 450 cover, encoded as WebP at quality 80:

```php
// Continued from the previous snippet.
$hero = $photo->cover(800, 450)->webp(80);

echo $hero."\n";
echo $hero->size()."\n";
```

```text
first-source.png -> cover=800x450 webp q80
800x450
```

Each call returns a new request and leaves `$photo` as it was. `cover()`
scales the picture until it fills the box and crops the overflow:
[Cover](transform/cover.md) shows where the crop falls and how to move it.
The request computes its output size from the header, so `size()` answers
before anything is rendered.

## Write the file

```php
// Continued from the previous snippet.
$hero->save('hero.webp');

echo Image::open('hero.webp')->sourceMetadata()."\n";
```

```text
webp 800x450
```

`save()` decodes the source, applies the cover, encodes WebP, and writes the
file atomically. It returns `void` on success and throws on failure. See
[Image safety](safety.md) for the default metadata policy.

![The 800 by 450 WebP cover](assets/examples/first-cover.webp)

## Render several widths

A responsive page needs the same picture at several widths. `widths()` turns
the request into an image set, and `store()` writes it to a directory:

```php
// Continued from the previous snippet.
$paths = $hero->widths(400, 800, 1200)->store('media');

foreach ($paths as $path) {
    echo Image::open($path)->sourceSize()."\n";
}
```

```text
400x225
800x450
1200x675
```

The three outputs keep the 16:9 box of the cover and render together from a
single decode of the source. `store()` names each file after the request that
produced it and returns the paths in the order you asked for them. Called
again with the same request on an unchanged source, it skips rendering, finds
the files, and returns the same paths.

---

The request you built is a value: it can be passed around, printed, compared
by signature, and rendered later. The [Transform](transform.md) operations
change what it produces, and [Image sets](image-sets.md) combine outputs of
any shape from one decode.
