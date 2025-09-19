<?php
// marketplace_academico_nodb.php
// Single-file academic marketplace (NO database, stores listings in listings.json)
// Requirements: PHP 7+, file write permissions for this folder and 'uploads/'
// Usage: place this file in your webroot (e.g., htdocs for XAMPP). Ensure 'uploads/' is writable.

$storageFile = __DIR__ . '/listings.json';
$uploadsDir = __DIR__ . '/uploads';
if (!is_dir($uploadsDir)) mkdir($uploadsDir, 0777, true);

function h($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Load listings from JSON (returns array of listings)
function load_listings($path) {
    if (!file_exists($path)) return [];
    $json = @file_get_contents($path);
    if (!$json) return [];
    $data = json_decode($json, true);
    if (!is_array($data)) return [];
    // Ensure each entry has expected keys
    return array_values(array_filter($data, function($item){
        return isset($item['id'], $item['title'], $item['description']);
    }));
}

// Save listings atomically
function save_listings($path, $listings) {
    $tmp = $path . '.tmp';
    $json = json_encode(array_values($listings), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($tmp, $json) === false) return false;
    return rename($tmp, $path);
}

$listings = load_listings($storageFile);

// Helper to generate next ID
function next_id($listings) {
    $max = 0;
    foreach ($listings as $l) if (!empty($l['id']) && $l['id'] > $max) $max = $l['id'];
    return $max + 1;
}

$errors = [];

// Handle create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $imagePath = null;

    if ($title === '') $errors[] = 'O título é obrigatório.';
    if ($description === '') $errors[] = 'A descrição é obrigatória.';

    // Image upload (optional)
    if (!empty($_FILES['image']['name'])) {
        $f = $_FILES['image'];
        if ($f['error'] === UPLOAD_ERR_OK) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $f['tmp_name']);
            finfo_close($finfo);
            $allowed = ['image/jpeg','image/png','image/gif'];
            if (!in_array($mime, $allowed)) {
                $errors[] = 'Tipo de imagem não permitido. Use JPG, PNG ou GIF.';
            } else {
                $ext = pathinfo($f['name'], PATHINFO_EXTENSION);
                $basename = bin2hex(random_bytes(8)) . '.' . $ext;
                $target = $uploadsDir . '/' . $basename;
                if (move_uploaded_file($f['tmp_name'], $target)) {
                    $imagePath = 'uploads/' . $basename;
                } else {
                    $errors[] = 'Falha ao mover o arquivo enviado.';
                }
            }
        } else {
            $errors[] = 'Erro no upload de imagem.';
        }
    }

    if (empty($errors)) {
        $new = [
            'id' => next_id($listings),
            'title' => $title,
            'description' => $description,
            'subject' => $subject,
            'price' => $price,
            'image' => $imagePath,
            'created_at' => date('c')
        ];
        array_unshift($listings, $new); // newest first
        if (!save_listings($storageFile, $listings)) {
            $errors[] = 'Falha ao salvar o anúncio. Verifique permissões de escrita.';
        } else {
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        foreach ($listings as $i => $l) {
            if ($l['id'] === $id) {
                // delete image file if any
                if (!empty($l['image']) && strpos($l['image'], 'uploads/') === 0) {
                    @unlink(__DIR__ . '/' . $l['image']);
                }
                array_splice($listings, $i, 1);
                save_listings($storageFile, $listings);
                break;
            }
        }
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Search / filter in-memory
$search = trim($_GET['q'] ?? '');
$subjectFilter = trim($_GET['subject'] ?? '');
$filtered = array_filter($listings, function($l) use ($search, $subjectFilter){
    if ($subjectFilter !== '' && (!isset($l['subject']) || $l['subject'] !== $subjectFilter)) return false;
    if ($search === '') return true;
    $hay = mb_strtolower($l['title'] . ' ' . $l['description'] . ' ' . ($l['subject'] ?? ''));
    return mb_strpos($hay, mb_strtolower($search)) !== false;
});

// Distinct subjects
$subjects = [];
foreach ($listings as $l) if (!empty($l['subject'])) $subjects[$l['subject']] = true;
$subjects = array_keys($subjects);

?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Marketplace Acadêmico — Sem banco</title>
<style>
:root{--bg:#f4f5f7;--card:#fff;--muted:#6b7280}
*{box-sizing:border-box}
body{font-family:Inter,system-ui,Arial,sans-serif;margin:0;background:var(--bg);color:#111}
.container{max-width:1000px;margin:28px auto;padding:20px}
.header{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}
.card{background:var(--card);padding:16px;border-radius:12px;box-shadow:0 6px 18px rgba(0,0,0,0.06)}
.grid{display:grid;grid-template-columns:1fr 320px;gap:18px}
.form-row{display:flex;gap:8px}
.input,textarea,select{width:100%;padding:10px;border:1px solid #e6e9ee;border-radius:8px}
.btn{display:inline-block;padding:8px 12px;border-radius:8px;border:0;background:#111;color:#fff;cursor:pointer}
.listing{display:flex;gap:12px;padding:12px;border-radius:8px;border:1px solid #eef2f7}
.listing img{width:110px;height:80px;object-fit:cover;border-radius:6px}
.small{font-size:0.9rem;color:var(--muted)}
.actions{display:flex;gap:8px}
@media (max-width:900px){.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h1>Marketplace Acadêmico — Sem banco</h1>
    <div class="small"></div>
  </div>

  <div class="grid">
    <div>
      <div class="card" style="margin-bottom:12px">
        <form method="get" style="display:flex;gap:8px;align-items:center">
          <input name="q" class="input" placeholder="Pesquisar título, descrição..." value="<?= h($search) ?>">
          <select name="subject" class="input" style="width:180px">
            <option value="">Todos os assuntos</option>
            <?php foreach($subjects as $s): ?>
              <option value="<?= h($s) ?>" <?= $s === $subjectFilter ? 'selected' : '' ?>><?= h($s) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn">Filtrar</button>
        </form>
      </div>

      <div class="card">
        <h2>Anúncios (<?= count($filtered) ?>)</h2>
        <?php if (empty($filtered)): ?>
          <p class="small">Nenhum anúncio encontrado.</p>
        <?php endif; ?>
        <?php foreach($filtered as $l): ?>
          <div class="listing" style="margin-bottom:10px">
            <?php if (!empty($l['image'])): ?>
              <img src="<?= h($l['image']) ?>" alt="<?= h($l['title']) ?>">
            <?php else: ?>
              <div style="width:110px;height:80px;border-radius:6px;background:#eef2f7;display:flex;align-items:center;justify-content:center;color:#9aa4b2">Sem imagem</div>
            <?php endif; ?>
            <div style="flex:1">
              <div style="display:flex;align-items:center;justify-content:space-between">
                <div>
                  <h3 style="margin:0;font-size:1.05rem"><?= h($l['title']) ?></h3>
                  <div class="small"><?= h($l['subject'] ?? '') ?> — <?= h($l['price'] ?? '') ?></div>
                </div>
                <div class="actions">
                  <form method="post" onsubmit="return confirm('Deletar este anúncio?')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <button type="submit" class="btn" style="background:#d83b3b">Apagar</button>
                  </form>
                </div>
              </div>
              <p class="small" style="margin-top:8px"><?= nl2br(h($l['description'])) ?></p>
              <div class="small">Criado: <?= h(date('Y-m-d H:i', strtotime($l['created_at']))) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <aside>
      <div class="card">
        <h2>Publicar anúncio</h2>
        <?php if (!empty($errors)): ?>
          <div style="margin-bottom:8px;color:#b91c1c">
            <?php foreach($errors as $e) echo '<div>' . h($e) . '</div>'; ?>
          </div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="action" value="create">
          <div style="margin-bottom:8px"><input name="title" class="input" placeholder="Título"></div>
          <div style="margin-bottom:8px"><input name="subject" class="input" placeholder="Assunto (ex: Matemática)"></div>
          <div style="margin-bottom:8px"><input name="price" class="input" placeholder="Preço (opcional)"></div>
          <div style="margin-bottom:8px"><textarea name="description" class="input" rows="5" placeholder="Descrição"></textarea></div>
          <div style="margin-bottom:8px"><input type="file" name="image" accept="image/*"></div>
          <div><button class="btn">Publicar</button></div>
        </form>
      </div>

      <div style="height:12px"></div>
      <div class="card small">
       
      </div>
    </aside>
  </div>
</div>
</body>
</html>
