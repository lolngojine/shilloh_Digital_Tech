<?php
// Profile photos. Files live in uploads/photos and are only served through photo.php,
// which checks who is asking. users.photo holds the file name, which changes on every upload.
declare(strict_types=1);

const PHOTO_DIR = ROOT . '/uploads/photos';
const PHOTO_MAX_BYTES = 3_000_000;
const PHOTO_SIZE = 320; // square, in pixels, when the server can resize images
const PHOTO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

// Saves the uploaded "photo" file for this person. Returns an error message, or null when it worked.
function save_photo(array $person): ?string
{
    $f = $_FILES['photo'] ?? null;
    if (!$f || !is_string($f['tmp_name']) || $f['error'] === UPLOAD_ERR_NO_FILE) return 'Choose a photo.';
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > PHOTO_MAX_BYTES) return 'Use a photo smaller than 3 MB.';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The photo could not be uploaded. Please try again.';
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !isset(PHOTO_TYPES[$info[2]])) return 'Use a JPG, PNG or WebP photo.';
    if ($info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 40_000_000) return 'Use a photo of a normal size, at least 32 pixels wide.';

    if (!is_dir(PHOTO_DIR) && !mkdir(PHOTO_DIR, 0775, true)) throw new RuntimeException('Cannot create ' . PHOTO_DIR);
    $base = $person['id'] . '-' . bin2hex(random_bytes(8));
    if (resize_photo($f['tmp_name'], $info[2], PHOTO_DIR . "/$base.jpg")) $file = "$base.jpg";
    else {
        $file = "$base." . PHOTO_TYPES[$info[2]]; // kept as uploaded
        if (!move_uploaded_file($f['tmp_name'], PHOTO_DIR . "/$file")) return 'The photo could not be saved. Please try again.';
    }
    if (!is_file(PHOTO_DIR . "/$file")) return 'The photo could not be saved. Please try again.';

    q('UPDATE users SET photo = ? WHERE id = ?', [$file, $person['id']]);
    delete_photo_file($person['photo'] ?? null);
    return null;
}

// Crops to a square and shrinks, which also strips camera data such as location.
// Returns false when the server has no image library, so the original is kept instead.
function resize_photo(string $from, int $type, string $to): bool
{
    if (!function_exists('imagecreatetruecolor')) return false;
    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($from),
        IMAGETYPE_PNG => @imagecreatefrompng($from),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($from) : false,
        default => false,
    };
    if (!$src) return false;
    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $out = imagecreatetruecolor(PHOTO_SIZE, PHOTO_SIZE);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // see-through parts become white
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), PHOTO_SIZE, PHOTO_SIZE, $side, $side);
    return imagejpeg($out, $to, 85);
}

function remove_photo(array $person): void
{
    q('UPDATE users SET photo = NULL WHERE id = ?', [$person['id']]);
    delete_photo_file($person['photo'] ?? null);
}

function delete_photo_file(?string $file): void
{
    if ($file && preg_match('/^\d+-[0-9a-f]{16}\.(jpg|png|webp)$/D', $file)) @unlink(PHOTO_DIR . "/$file");
}

// Handles the forms drawn by photo_form(). Returns true when one of them was submitted.
function handle_photo(array $person, string $whose): bool
{
    if (post('action') === 'photo') {
        $err = save_photo($person);
        if (!$err && $whose !== 'Your') audit("changed the photo of {$person['email']}");
        flash($err ?? "$whose photo is saved.", $err ? 'error' : 'ok');
        return true;
    }
    if (post('action') === 'remove_photo') {
        remove_photo($person);
        if ($whose !== 'Your') audit("removed the photo of {$person['email']}");
        flash("$whose photo is removed.");
        return true;
    }
    return false;
}

// $fields are extra hidden fields, such as the id of the person on a list page.
function photo_form(array $person, array $fields = [], bool $compact = false): void
{
    $hidden = '';
    foreach ($fields as $k => $v) $hidden .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    $label = !empty($person['photo']) ? 'Change photo' : 'Add photo';
    echo '<form method="post" enctype="multipart/form-data" class="photo-form' . ($compact ? ' compact' : '') . '">' . csrf_field() . $hidden
        . '<input type="hidden" name="action" value="photo">';
    if (!$compact) echo avatar($person, 'avatar-lg');
    echo '<label>' . ($compact ? '<span class="visually-hidden">' . e($label) . ' for ' . e($person['name']) . '</span>' : e($label))
        . '<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required data-photo-input></label>'
        . ($compact ? '' : '<small>JPG, PNG or WebP, up to 3 MB. A square photo of the face works best.</small>')
        . '<button class="' . ($compact ? 'btn-plain' : 'btn btn-small') . '">Upload</button></form>';
    if (!empty($person['photo'])) action_button('Remove photo', 'remove_photo', $fields, 'Remove the photo of ' . $person['name'] . '?', 'btn-plain danger');
}
