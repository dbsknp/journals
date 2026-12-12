<?php
// Secure upload handling

function upload_dir(string $sub): string {
    $d = APP_ROOT . '/uploads/' . $sub;
    if (!is_dir($d)) { @mkdir($d, 0755, true); }
    return $d;
}
function upload_err_text(int $c): string {
    $m = [UPLOAD_ERR_INI_SIZE => 'File exceeds the server upload limit (php.ini).', UPLOAD_ERR_FORM_SIZE => 'File too large.', UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder missing.', UPLOAD_ERR_CANT_WRITE => 'Server could not write the file.', UPLOAD_ERR_EXTENSION => 'Upload blocked by a server extension.'];
    return $m[$c] ?? 'Upload failed.';
}
function has_upload(string $field): bool {
    return isset($_FILES[$field]) && is_array($_FILES[$field]) && !is_array($_FILES[$field]['error']) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE;
}
function record_upload(?int $articleId, string $type, string $orig, string $stored, string $mime, int $size): void {
    $u = admin_user();
    q('INSERT INTO uploaded_files (article_id, file_type, original_name, stored_name, mime_type, size_bytes, uploaded_by) VALUES (?,?,?,?,?,?,?)',
        [$articleId, $type, mb_substr($orig, 0, 255), $stored, $mime, $size, $u ? $u['id'] : null]);
}
function save_pdf(string $field, int $articleId): string {
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_err_text((int)$f['error']));
    $max = max(1, (int)setting('max_pdf_mb', '20')) * 1048576;
    if ($f['size'] > $max) throw new RuntimeException('PDF is larger than the allowed ' . (int)setting('max_pdf_mb', '20') . ' MB.');
    if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'pdf') throw new RuntimeException('Only .pdf files are allowed.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $fh = fopen($f['tmp_name'], 'rb'); $head = fread($fh, 5); fclose($fh);
    if ($head !== '%PDF-') throw new RuntimeException('File is not a valid PDF.');
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if ($mime !== 'application/pdf') throw new RuntimeException('File type ' . $mime . ' is not allowed. Upload a PDF.');
    }
    $slug = (string)val('SELECT slug FROM articles WHERE id = ?', [$articleId]);
    $name = ($slug !== '' ? substr($slug, 0, 60) : 'article') . '-' . $articleId . '.pdf';
    if (!move_uploaded_file($f['tmp_name'], upload_dir('articles') . '/' . $name)) throw new RuntimeException('Could not save the PDF. Check that uploads/articles is writable.');
    @chmod(upload_dir('articles') . '/' . $name, 0644);
    q("DELETE FROM uploaded_files WHERE file_type = 'article_pdf' AND stored_name = ?", [$name]);
    record_upload($articleId, 'article_pdf', $f['name'], $name, 'application/pdf', (int)$f['size']);
    return $name;
}
function delete_pdf_file(?string $name): void {
    if (!$name || $name !== basename($name)) return;
    $p = upload_dir('articles') . '/' . $name;
    if (is_file($p)) @unlink($p);
    q("DELETE FROM uploaded_files WHERE file_type = 'article_pdf' AND stored_name = ?", [$name]);
}
function save_image(string $field, string $prefix): string {
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_err_text((int)$f['error']));
    $max = max(1, (int)setting('max_image_mb', '3')) * 1048576;
    if ($f['size'] > $max) throw new RuntimeException('Image is larger than the allowed ' . (int)setting('max_image_mb', '3') . ' MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($ext[$info[2]])) throw new RuntimeException('Only JPG, PNG, GIF or WEBP images are allowed.');
    $name = slugify($prefix, 30) . '-' . bin2hex(random_bytes(4)) . '.' . $ext[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], upload_dir('images') . '/' . $name)) throw new RuntimeException('Could not save the image. Check that uploads/images is writable.');
    @chmod(upload_dir('images') . '/' . $name, 0644);
    record_upload(null, 'image', $f['name'], $name, $info['mime'], (int)$f['size']);
    return $name;
}
function delete_image_file(?string $name): void {
    if (!$name || $name !== basename($name)) return;
    $p = upload_dir('images') . '/' . $name;
    if (is_file($p)) @unlink($p);
    q("DELETE FROM uploaded_files WHERE file_type = 'image' AND stored_name = ?", [$name]);
}
function save_template(string $field, string $prefix = 'manuscript-template'): string {
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_err_text((int)$f['error']));
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['doc', 'docx', 'rtf', 'odt', 'pdf', 'tex', 'zip'], true)) throw new RuntimeException('Template must be .doc, .docx, .rtf, .odt, .tex, .zip or .pdf.');
    if ($f['size'] > 10 * 1048576) throw new RuntimeException('Template is larger than 10 MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $name = preg_replace('/[^a-z0-9-]+/', '', strtolower($prefix)) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;   // Word, LaTeX, copyright form ...
    if (!move_uploaded_file($f['tmp_name'], upload_dir('templates') . '/' . $name)) throw new RuntimeException('Could not save the template.');
    @chmod(upload_dir('templates') . '/' . $name, 0644);
    record_upload(null, 'template', $f['name'], $name, 'application/octet-stream', (int)$f['size']);
    return $name;
}

/** Original file name as the author/admin uploaded it, made safe for a download attribute / header. */
function clean_upload_name(string $n): string {
    $n = basename(str_replace('\\', '/', $n));
    $n = preg_replace('/[\x00-\x1F\x7F"<>|*?:\/\\\\]+/u', '', (string)$n);
    $n = trim((string)$n);
    $base = pathinfo($n, PATHINFO_FILENAME);
    if (mb_strlen($base) > 140) $base = mb_substr($base, 0, 140);
    return ($base !== '' ? $base : 'article') . '.pdf';
}

/** Favicon: ICO, PNG, JPG, GIF or WEBP (max 1 MB). */
function save_favicon(string $field): string {
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_err_text((int)$f['error']));
    if ($f['size'] > 1048576) throw new RuntimeException('Favicon must be smaller than 1 MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $fh = fopen($f['tmp_name'], 'rb'); $head = fread($fh, 4); fclose($fh);
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if ($head === "\x00\x00\x01\x00") { $e = 'ico'; $mime = 'image/x-icon'; }
    elseif ($info && isset($ext[$info[2]])) { $e = $ext[$info[2]]; $mime = $info['mime']; }
    else throw new RuntimeException('Favicon must be an ICO, PNG, JPG, GIF or WEBP file.');
    $name = 'favicon-' . bin2hex(random_bytes(4)) . '.' . $e;
    if (!move_uploaded_file($f['tmp_name'], upload_dir('images') . '/' . $name)) throw new RuntimeException('Could not save the favicon.');
    @chmod(upload_dir('images') . '/' . $name, 0644);
    record_upload(null, 'image', $f['name'], $name, $mime, (int)$f['size']);
    return $name;
}
