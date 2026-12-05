# Image preset lookup

`Image::forge()->preset('catalog.small')` first checks for an exact
`catalog.small` key in `image.presets`. If that key does not exist, it follows the
dot-separated path `catalog` → `small`. Existing literal keys therefore retain
precedence over the new nested lookup.

```php
'presets' => array(
    'catalog' => array(
        'small' => array(
            'quality' => 85,
            'actions' => array(array('crop_resize', 160, 160)),
        ),
    ),
),
```

The name must be a non-empty string or an integer key. Numeric key `0` remains
valid. Passing `null`, an array, a boolean, a float or an object raises
`InvalidArgumentException`; it cannot select the whole preset map. The selected
value must be an array. Missing keys and invalid values raise the same exception
type.

An empty preset array is valid and retains the existing configuration, including
any existing actions. Presets still temporarily override configuration and
support the existing positional `$1`, `$2`, … action arguments. Configuration is
restored even if an action throws an exception or a PHP error. Already executed
or queued image actions are not rolled back.

`tests/remaster/ImagePresetTest.php` covers nested and literal keys, numeric names,
empty presets, invalid names and values, positional arguments, and configuration
restoration. It uses a small test driver to exercise preset dispatch without
requiring GD, Imagick or ImageMagick; this is not image-rendering acceptance
testing for those extensions.
