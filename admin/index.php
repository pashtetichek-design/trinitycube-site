<?php
/* TRINITY — проста адмінка: корисні статті та афіша заходів.
   Дані зберігаються в ../data/content.json, фото в ../uploads/ */
declare(strict_types=1);
require __DIR__ . '/../api/config.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

const DATA_FILE = __DIR__ . '/../data/content.json';
const BACKUP_FILE = __DIR__ . '/../data/content.backup.json';
const UPLOAD_DIR = __DIR__ . '/../uploads/';

$TYPES = [
    'articles' => ['label' => 'Корисні статті', 'one' => 'статтю'],
    'events'   => ['label' => 'Афіша заходів', 'one' => 'подію'],
];
$CATEGORIES = ['Здоров\'я', 'Краса', 'Дитячий розвиток', 'Мистецтво', 'Новини клубу'];
$TAGS = ['TRINITY Sunday', 'TRINITY Fest', 'TRINITY Art', 'Бранч', 'Лекція', 'Майстер-клас'];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function load_data(): array {
    $d = is_file(DATA_FILE) ? json_decode((string)file_get_contents(DATA_FILE), true) : null;
    if (!is_array($d)) $d = [];
    $d += ['articles' => [], 'events' => []];
    return $d;
}
function save_data(array $d): bool {
    if (is_file(DATA_FILE)) @copy(DATA_FILE, BACKUP_FILE);
    $json = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = DATA_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return rename($tmp, DATA_FILE);
}
function slugify(string $s): string {
    $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'h','ґ'=>'g','д'=>'d','е'=>'e','є'=>'ie','ж'=>'zh','з'=>'z','и'=>'y','і'=>'i','ї'=>'i','й'=>'i','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ь'=>'','ю'=>'iu','я'=>'ia','ы'=>'y','э'=>'e','ё'=>'e','ъ'=>''];
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim(substr($s, 0, 60), '-');
    return $s !== '' ? $s : 'item';
}
function unique_id(array $items, string $base, ?string $except): string {
    $ids = array_column($items, 'id');
    $id = $base; $n = 2;
    while (in_array($id, $ids, true) && $id !== $except) { $id = $base . '-' . $n++; }
    return $id;
}
function handle_upload(): ?string {
    if (empty($_FILES['upload']) || $_FILES['upload']['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES['upload'];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Не вдалося завантажити фото (код ' . $f['error'] . ').');
    if ($f['size'] > 6 * 1024 * 1024) throw new RuntimeException('Фото завелике: максимум 6 МБ.');
    $info = @getimagesize($f['tmp_name']);
    $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
    if (!$ext) throw new RuntimeException('Підходять лише JPG, PNG або WEBP.');
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $name = date('Ym') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) throw new RuntimeException('Не вдалося зберегти фото.');
    return 'uploads/' . $name;
}
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Сесія застаріла. Оновіть сторінку.'); }
}
function redirect(string $q = ''): void { header('Location: ./' . ($q ? '?' . $q : '')); exit; }

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$error = null;

/* ---------- вхід / вихід ---------- */
$configured = (bool)preg_match('/^[0-9a-f]{64}$/', ADMIN_PASSWORD_SHA256);
if (isset($_POST['action']) && $_POST['action'] === 'login') {
    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0);
    if ($_SESSION['fails'] >= 5 && (time() - ($_SESSION['fail_at'] ?? 0)) < 300) {
        $error = 'Забагато спроб. Спробуйте через 5 хвилин.';
    } elseif ($configured && hash_equals(ADMIN_PASSWORD_SHA256, hash('sha256', (string)($_POST['password'] ?? '')))) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true; $_SESSION['fails'] = 0;
        redirect();
    } else {
        sleep(1);
        $_SESSION['fails']++; $_SESSION['fail_at'] = time();
        $error = $configured ? 'Невірний пароль.' : 'Спочатку задайте пароль у файлі api/config.php.';
    }
}
if (isset($_GET['logout'])) { session_destroy(); redirect(); }
$authed = !empty($_SESSION['admin']);

/* ---------- дії ---------- */
if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    check_csrf();
    $type = $_POST['type'] ?? '';
    if (!isset($TYPES[$type])) redirect();
    $data = load_data();
    $items = $data[$type];

    if ($_POST['action'] === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $data[$type] = array_values(array_filter($items, fn($x) => ($x['id'] ?? '') !== $id));
        save_data($data);
        $_SESSION['flash'] = 'Видалено.';
        redirect('tab=' . $type);
    }

    if ($_POST['action'] === 'save') {
        try {
            $orig = (string)($_POST['orig_id'] ?? '');
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') throw new RuntimeException('Вкажіть заголовок.');
            $image = handle_upload() ?? trim((string)($_POST['image'] ?? ''));
            if ($image !== '' && !preg_match('~^(uploads|images|assets/img)/[\w\-./]+$~u', $image)) throw new RuntimeException('Невірний шлях до фото.');

            if ($type === 'articles') {
                $item = [
                    'title' => mb_substr($title, 0, 200),
                    'category' => mb_substr(trim((string)($_POST['category'] ?? '')), 0, 60),
                    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? $_POST['date'] : date('Y-m-d'),
                    'image' => $image,
                    'excerpt' => mb_substr(trim((string)($_POST['excerpt'] ?? '')), 0, 400),
                    'body' => str_replace("\r\n", "\n", trim((string)($_POST['body'] ?? ''))),
                ];
                if (!empty($_POST['hidden'])) $item['hidden'] = true;
            } else {
                $date = (string)($_POST['date'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $date)) throw new RuntimeException('Вкажіть дату події.');
                $item = [
                    'title' => mb_substr($title, 0, 200),
                    'tag' => mb_substr(trim((string)($_POST['tag'] ?? '')), 0, 60),
                    'date' => $date,
                    'image' => $image,
                    'text' => mb_substr(trim((string)($_POST['text'] ?? '')), 0, 400),
                ];
            }
            $item = ['id' => $orig !== '' ? $orig : unique_id($items, slugify($title), null)] + $item;

            $found = false;
            foreach ($items as $i => $x) {
                if (($x['id'] ?? '') === $orig && $orig !== '') { $items[$i] = $item; $found = true; break; }
            }
            if (!$found) array_unshift($items, $item);
            $data[$type] = $items;
            if (!save_data($data)) throw new RuntimeException('Не вдалося записати data/content.json. Перевірте права на папку data.');
            $_SESSION['flash'] = 'Збережено. Зміни вже на сайті.';
            redirect('tab=' . $type);
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
            $_GET['edit'] = $_POST['orig_id'] ?: 'new';
            $_GET['tab'] = $type;
            $draft = $_POST;
        }
    }
}

$data = load_data();
$tab = isset($TYPES[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'articles';
$editId = $_GET['edit'] ?? null;
$editing = null;
if ($authed && $editId !== null) {
    $editing = $editId === 'new' ? [] : (array_values(array_filter($data[$tab], fn($x) => ($x['id'] ?? '') === $editId))[0] ?? null);
    if (isset($draft)) $editing = array_merge($editing ?? [], $draft);
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Адмінка — TRINITY</title>
<link rel="icon" href="../favicon.ico">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root { --cream:#fbf8f4; --sand:#f3ebe4; --brand:#b08d78; --dark:#93725f; --ink:#2b2724; --muted:#6f645c; --line:#e9ddd3; }
  * { box-sizing: border-box; }
  body { margin:0; font-family: Montserrat, system-ui, sans-serif; background: var(--cream); color: var(--ink); font-size: 15px; }
  a { color: var(--dark); }
  header { background:#fff; border-bottom:1px solid var(--line); padding: 14px 24px; display:flex; align-items:center; gap:16px; }
  header svg { width: 28px; color: var(--brand); }
  header b { letter-spacing:.2em; }
  header .sp { flex:1; }
  main { max-width: 980px; margin: 30px auto; padding: 0 20px; }
  .tabs { display:flex; gap:8px; margin-bottom: 20px; flex-wrap: wrap; }
  .tabs a { padding: 10px 18px; border-radius: 30px; text-decoration:none; color: var(--ink); background: var(--sand); }
  .tabs a.on { background: var(--brand); color:#fff; }
  .box { background:#fff; border:1px solid var(--line); border-radius: 10px; padding: 24px; }
  table { width:100%; border-collapse: collapse; }
  td, th { text-align:left; padding: 12px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
  th { font-size: 12px; text-transform: uppercase; letter-spacing:.1em; color: var(--muted); font-weight:600; }
  td img { width: 72px; height: 52px; object-fit: cover; border-radius: 4px; background: var(--sand); }
  .btn { display:inline-block; border:1px solid var(--brand); background: var(--brand); color:#fff; padding: 10px 18px; border-radius: 6px; font: inherit; font-size: 14px; cursor:pointer; text-decoration:none; }
  .btn.ghost { background:transparent; color: var(--dark); }
  .btn.danger { background:transparent; color:#a84436; border-color:#e2b7b0; }
  .row { display:flex; gap: 8px; flex-wrap: wrap; align-items:center; }
  label { display:block; font-weight:600; font-size: 13px; margin: 16px 0 6px; }
  input[type=text], input[type=date], input[type=datetime-local], select, textarea { width:100%; padding: 11px 12px; border:1px solid var(--line); border-radius: 6px; font: inherit; background:#fff; }
  textarea { min-height: 90px; resize: vertical; }
  textarea.body { min-height: 320px; line-height: 1.6; }
  .hint { font-size: 12px; color: var(--muted); margin-top: 5px; }
  .grid2 { display:grid; grid-template-columns: 1fr 1fr; gap: 0 20px; }
  .msg { padding: 12px 16px; border-radius: 6px; margin-bottom: 18px; }
  .msg.ok { background:#eef5ec; color:#2f5d2a; }
  .msg.err { background:#f8e9e6; color:#8a3226; }
  .muted { color: var(--muted); }
  .pill { font-size: 11px; background: var(--sand); padding: 3px 8px; border-radius: 20px; }
  .login { max-width: 380px; margin: 12vh auto; }
  .preview { margin-top: 10px; max-width: 260px; border-radius: 6px; }
  @media (max-width: 640px) { .grid2 { grid-template-columns: 1fr; } td:nth-child(1) { display:none; } }
</style>
</head>
<body>
<svg width="0" height="0" style="position:absolute"><symbol id="mark" viewBox="397 259 287 340"><g fill="currentColor"><polygon points="397,341 540,259 684,341 684,378 540,460 540,424 654,358 609,333 495,399 495,433 465,416 465,381 578,316 540,294 427,358 427,394 397,378"/><polygon points="397,413 540,495 684,413 684,449 540,531 397,449"/><polygon points="397,481 540,563 684,481 684,517 540,599 397,517"/></g></symbol></svg>

<?php if (!$authed): ?>
  <div class="login box">
    <div class="row" style="margin-bottom:10px"><svg width="30" height="36" style="color:#b08d78"><use href="#mark"/></svg><b style="letter-spacing:.2em">TRINITY</b></div>
    <h2 style="font-weight:500;margin:6px 0 4px">Вхід до адмінки</h2>
    <p class="muted" style="margin-top:0">Статті та афіша заходів на головній сторінці.</p>
    <?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="action" value="login">
      <label for="pw">Пароль</label>
      <input type="password" id="pw" name="password" required autofocus style="width:100%;padding:11px 12px;border:1px solid #e9ddd3;border-radius:6px;font:inherit">
      <p><button class="btn" style="width:100%">Увійти</button></p>
    </form>
  </div>
<?php else: ?>
  <header>
    <svg style="height:34px"><use href="#mark"/></svg><b>TRINITY</b><span class="muted">адмінка</span>
    <span class="sp"></span>
    <a href="../" target="_blank">Відкрити сайт ↗</a>
    <a href="?logout=1">Вийти</a>
  </header>
  <main>
    <div class="tabs">
      <?php foreach ($TYPES as $k => $t): ?>
        <a href="?tab=<?= $k ?>" class="<?= $k === $tab ? 'on' : '' ?>"><?= h($t['label']) ?> (<?= count($data[$k]) ?>)</a>
      <?php endforeach; ?>
    </div>
    <?php if ($flash): ?><div class="msg ok"><?= h($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>

    <?php if ($editing !== null): $e = $editing; ?>
      <div class="box">
        <h2 style="font-weight:500;margin-top:0"><?= empty($e['id']) && empty($e['orig_id']) ? 'Додати ' . h($TYPES[$tab]['one']) : 'Редагувати ' . h($TYPES[$tab]['one']) ?></h2>
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="type" value="<?= h($tab) ?>">
          <input type="hidden" name="orig_id" value="<?= h($e['id'] ?? ($e['orig_id'] ?? '')) ?>">

          <label for="title">Заголовок</label>
          <input type="text" id="title" name="title" value="<?= h($e['title'] ?? '') ?>" required maxlength="200">

          <div class="grid2">
            <?php if ($tab === 'articles'): ?>
              <div>
                <label for="category">Рубрика</label>
                <input type="text" id="category" name="category" list="cats" value="<?= h($e['category'] ?? '') ?>">
                <datalist id="cats"><?php foreach ($CATEGORIES as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
              </div>
              <div>
                <label for="date">Дата публікації</label>
                <input type="date" id="date" name="date" value="<?= h($e['date'] ?? date('Y-m-d')) ?>">
              </div>
            <?php else: ?>
              <div>
                <label for="tag">Тип події</label>
                <input type="text" id="tag" name="tag" list="tags" value="<?= h($e['tag'] ?? '') ?>">
                <datalist id="tags"><?php foreach ($TAGS as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
              </div>
              <div>
                <label for="date">Дата і час</label>
                <input type="datetime-local" id="date" name="date" value="<?= h($e['date'] ?? '') ?>" required>
                <div class="hint">Минулі події автоматично зникають з головної.</div>
              </div>
            <?php endif; ?>
          </div>

          <label for="upload">Фото</label>
          <input type="file" id="upload" name="upload" accept="image/jpeg,image/png,image/webp">
          <div class="hint">JPG, PNG або WEBP до 6 МБ. Краще горизонтальне, від 1200 px завширшки.</div>
          <input type="hidden" name="image" value="<?= h($e['image'] ?? '') ?>">
          <?php if (!empty($e['image'])): ?><img class="preview" src="../<?= h($e['image']) ?>" alt=""><?php endif; ?>

          <?php if ($tab === 'articles'): ?>
            <label for="excerpt">Короткий опис (на картці)</label>
            <textarea id="excerpt" name="excerpt" maxlength="400"><?= h($e['excerpt'] ?? '') ?></textarea>
            <label for="body">Текст статті</label>
            <textarea class="body" id="body" name="body"><?= h($e['body'] ?? '') ?></textarea>
            <div class="hint">Порожній рядок — новий абзац. Рядок, що починається з «## », стане підзаголовком.</div>
            <label style="font-weight:400"><input type="checkbox" name="hidden" value="1" <?= !empty($e['hidden']) ? 'checked' : '' ?>> Чернетка (не показувати на сайті)</label>
          <?php else: ?>
            <label for="text">Опис</label>
            <textarea id="text" name="text" maxlength="400"><?= h($e['text'] ?? '') ?></textarea>
          <?php endif; ?>

          <p class="row" style="margin-top:24px">
            <button class="btn">Зберегти</button>
            <a class="btn ghost" href="?tab=<?= h($tab) ?>">Скасувати</a>
          </p>
        </form>
      </div>
    <?php else: ?>
      <div class="box">
        <div class="row" style="justify-content:space-between;margin-bottom:10px">
          <h2 style="font-weight:500;margin:0"><?= h($TYPES[$tab]['label']) ?></h2>
          <a class="btn" href="?tab=<?= $tab ?>&edit=new">+ Додати <?= h($TYPES[$tab]['one']) ?></a>
        </div>
        <p class="muted" style="margin-top:0"><?= $tab === 'articles' ? 'На головній показуються 3 найновіші статті, решта — на сторінці «Усі статті».' : 'На головній показуються 3 найближчі майбутні події.' ?></p>
        <?php if (!$data[$tab]): ?>
          <p class="muted">Поки що порожньо.</p>
        <?php else: ?>
          <table>
            <tr><th></th><th>Назва</th><th>Дата</th><th></th></tr>
            <?php foreach ($data[$tab] as $x): ?>
              <tr>
                <td><?php if (!empty($x['image'])): ?><img src="../<?= h($x['image']) ?>" alt=""><?php endif; ?></td>
                <td>
                  <?= h($x['title'] ?? '') ?><br>
                  <span class="pill"><?= h($x['category'] ?? ($x['tag'] ?? '')) ?></span>
                  <?php if (!empty($x['hidden'])): ?><span class="pill">чернетка</span><?php endif; ?>
                </td>
                <td class="muted" style="white-space:nowrap"><?= h(str_replace('T', ' ', (string)($x['date'] ?? ''))) ?></td>
                <td>
                  <div class="row" style="justify-content:flex-end">
                    <a class="btn ghost" href="?tab=<?= $tab ?>&edit=<?= urlencode((string)$x['id']) ?>">Змінити</a>
                    <form method="post" onsubmit="return confirm('Видалити «<?= h(addslashes((string)($x['title'] ?? ''))) ?>»?')">
                      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="type" value="<?= h($tab) ?>">
                      <input type="hidden" name="id" value="<?= h($x['id']) ?>">
                      <button class="btn danger">Видалити</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </table>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </main>
<?php endif; ?>
</body>
</html>
