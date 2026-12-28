# Storage

A store caches each derivative under a name computed from its request.
Later requests reuse the existing file.
For a single file at a path you choose, `save()` is enough.

```php
use Alto\Image\Image;
use Alto\Image\Store\LocalStore;

$store = new LocalStore('media');
$hero = Image::open('photo.jpg')->cover(800, 450)->webp(80);

var_dump($store->has($hero));

$path = $hero->store($store);

var_dump($store->has($hero));
var_dump($path === $store->path($hero));
```

```text
bool(false)
bool(true)
bool(true)
```

`path()` computes the name without reading the pixels or touching the
directory, so a template can print the URL of a derivative before it exists.
`store()` renders and writes the file when it is missing, and returns its path
either way.

Both stores use `$image->format()` for the extension. It returns the requested
format or, by default, the source format. Flysystem uses it for the MIME
type too. You can cache a trimmed image even when its size depends on pixels.

```php
// Continued from the previous snippet.
$trimmed = Image::open('photo.jpg')->trim()->webp();

echo $trimmed->format()->value."\n";
$path = $trimmed->store($store);
var_dump($store->has($trimmed));
```

```text
webp
bool(true)
```

For `escape()`, pass a stable `identity` and change it when the callback
changes. Without it, `signature()` and both stores throw `UnmeasurableException`.

## Save one file

`save()` writes one request to the path you pass, and returns nothing:

```php
// Continued from the previous snippet.
$hero->save('public/hero.webp');

echo Image::open('public/hero.webp')->sourceSize()."\n";
```

```text
800x450
```

It creates missing directories, writes a temporary file next to the target,
and renames it into place, so a reader always sees a complete file. An existing
file at that path is replaced. [Encoding](encoding.md) explains how the path
extension and the request format must agree.

## Local store

`LocalStore` writes under a root directory, in sixteen subdirectories named
after the first character of the signature:

- `path($image)`: the path of the derivative, existing or still to render.
- `has($image)`: whether the file exists.
- `ensureOne($image)`: returns the path of the derivative, rendering it first
  when it is missing. `$image->store($store)` calls it.
- `ensureMany($set)`: the same for an image set, in one batch, returning the
  paths in member order. `$set->store($store)` calls it.
- `prune($before)`: deletes files last read or written before that moment,
  returns how many went.

`store('media')`, with a directory instead of a store, creates a `LocalStore`
for that directory.

> [!WARNING]
> `prune()` deletes every old file under the root, derivatives and any other
> file. Give the store a directory of its own.

## Derivative names

A name joins the source file name, the request signature, and the format
extension: `media/7/photo-70cad9fe39ff692d.webp`. The signature covers the
source identity, the operations, the encoding, and the driver when `using()`
pins one.

For a file, the source identity comes from its path, inode, size, and
modification and change times. Replacing the file, or copying the media
directory to another server, gives new names, and the derivatives render
again. When the application versions its files, name the source
yourself with `identifiedBy()`:

```php
// Continued from the previous snippet.
use Alto\Image\Source;

$source = Source::file('photo.jpg')->identifiedBy(fn (string $path): string => 'photo-v1');
$versioned = Image::open($source)->cover(800, 450)->webp(80);

echo $store->path($versioned)."\n";
```

```text
media/7/photo-70cad9fe39ff692d.webp
```

The closure receives the path and returns a string that changes whenever the
file content does: a version number, a content hash stored in a database.
Sources built with `Source::bytes()` or `Source::stream()` are identified by a
hash of their content.

## Flysystem

`FlysystemStore` writes through any Flysystem 3 filesystem: S3, Azure, SFTP,
or a local adapter. It needs `league/flysystem`.

```php
// Continued from the previous snippet.
use Alto\Image\Store\FlysystemStore;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;

$filesystem = new Filesystem(new LocalFilesystemAdapter(__DIR__.'/cdn'));
$remote = new FlysystemStore($filesystem, prefix: 'images');

echo $versioned->store($remote)."\n";
```

```text
images/7/photo-70cad9fe39ff692d.webp
```

Paths are relative to the filesystem root. Files are written with public
visibility and the media type of their format. The write goes through the
adapter in one call, with whatever atomicity the adapter offers. `prune()`
compares the last modification time reported by the adapter.

## Concurrent workers

Two workers that miss the same derivative at the same moment can both render it.
To render it once, pass a critical section: a closure that receives a key and
the work, runs the work under a lock of your choice, and returns its result:

```php
// Continued from the previous snippet.
$keys = [];

$locked = new LocalStore('media', criticalSection: function (string $key, Closure $work) use (&$keys): array {
    $keys[] = $key;

    return $work();
});

$versioned->widths(400, 800)->store($locked);

echo implode("\n", $keys)."\n";
```

```text
alto-image-photo-v1
```

The key is the same for every request on one source, so overlapping sets wait
for each other. The work checks the store again before rendering, then writes
the missing files. In production, acquire your lock (a Symfony Lock, a Redis
lock, a database advisory lock) around `$work()`, and return what it
returns.

## Custom stores

Implement `StoreInterface`. Build paths from `$image->signature()` and
`$image->format()->extension()`. Use `has()` to check for existing outputs.
Return the path from `ensureOne()` and a list of paths in request order from
`ensureMany()`. Call `$set->bytes()` on the missing members to render them
in one batch. Use `prune()` to remove old entries.

## Limits and failures

- A write that fails throws `Alto\Image\Exception\StoreException`, from
  `save()` and from stores: a directory that cannot be created, a temporary
  file that cannot be written or renamed, an adapter error.
- A critical section that returns something other than the list of paths of
  its work throws `StoreException`.
- `new LocalStore('/')` throws `InvalidArgumentException`: the store needs a
  directory of its own.
