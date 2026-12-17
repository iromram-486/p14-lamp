<?php
// Inventario de productos - P14 Portainer, apartado 3 (LAMP)
// Alta, listado, búsqueda, edición y borrado contra MariaDB.
// Los datos de conexión llegan como variables de entorno del stack.

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST'), getenv('DB_NAME')),
        getenv('DB_USER'),
        getenv('DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('<h1>Sin conexión con la base de datos</h1><p>' . $h($e->getMessage()) . '</p>');
}

// Datos del formulario, limpios y validados
function leerProducto(): array {
    $p = [
        'nombre'    => trim($_POST['nombre'] ?? ''),
        'categoria' => trim($_POST['categoria'] ?? ''),
        'precio'    => str_replace(',', '.', trim($_POST['precio'] ?? '')),
        'stock'     => trim($_POST['stock'] ?? ''),
    ];
    $errores = [];
    if ($p['nombre'] === '' || mb_strlen($p['nombre']) > 100)    $errores[] = 'El nombre es obligatorio (máximo 100 caracteres).';
    if ($p['categoria'] === '' || mb_strlen($p['categoria']) > 50) $errores[] = 'La categoría es obligatoria (máximo 50 caracteres).';
    if (!is_numeric($p['precio']) || $p['precio'] < 0)            $errores[] = 'El precio debe ser un número positivo.';
    if (filter_var($p['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) $errores[] = 'El stock debe ser un entero positivo.';
    return [$p, $errores];
}

$accion  = $_POST['accion'] ?? '';
$errores = [];

// Sentencias preparadas: los datos nunca se mezclan con el SQL (contra inyección SQL)
if ($accion === 'crear' || $accion === 'actualizar') {
    [$p, $errores] = leerProducto();
    if (!$errores) {
        if ($accion === 'crear') {
            $st = $pdo->prepare('INSERT INTO productos (nombre, categoria, precio, stock) VALUES (?, ?, ?, ?)');
            $st->execute([$p['nombre'], $p['categoria'], $p['precio'], $p['stock']]);
        } else {
            $st = $pdo->prepare('UPDATE productos SET nombre = ?, categoria = ?, precio = ?, stock = ? WHERE id = ?');
            $st->execute([$p['nombre'], $p['categoria'], $p['precio'], $p['stock'], (int)$_POST['id']]);
        }
        header('Location: ./');   // patrón POST-redirect-GET: recargar no repite la acción
        exit;
    }
}
if ($accion === 'borrar') {
    $pdo->prepare('DELETE FROM productos WHERE id = ?')->execute([(int)$_POST['id']]);
    header('Location: ./');
    exit;
}

// Producto en edición (?editar=ID)
$edit = null;
if (isset($_GET['editar'])) {
    $st = $pdo->prepare('SELECT * FROM productos WHERE id = ?');
    $st->execute([(int)$_GET['editar']]);
    $edit = $st->fetch() ?: null;
}
if ($errores) $edit = ['id' => $_POST['id'] ?? null] + $p;   // conserva lo escrito

// Listado con búsqueda opcional (?q=texto)
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $st = $pdo->prepare('SELECT * FROM productos WHERE nombre LIKE ? OR categoria LIKE ? ORDER BY nombre');
    $st->execute(["%$q%", "%$q%"]);
} else {
    $st = $pdo->query('SELECT * FROM productos ORDER BY nombre');
}
$productos = $st->fetchAll();

$resumen = $pdo->query('SELECT COUNT(*) AS n, COALESCE(SUM(stock), 0) AS uds, COALESCE(SUM(precio * stock), 0) AS valor FROM productos')->fetch();
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
$eur = fn($n) => number_format((float)$n, 2, ',', '.') . ' €';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inventario · LAMP P14</title>
<style>
  body { font-family: Arial, sans-serif; margin: 0; background: #f4f6fa; color: #1f2933; }
  header { background: #1f3864; color: #fff; padding: 18px 28px; }
  header h1 { margin: 0; font-size: 22px; }
  header p { margin: 4px 0 0; font-size: 13px; opacity: .85; }
  main { max-width: 1000px; margin: 24px auto; padding: 0 16px; }
  .tarjetas { display: flex; gap: 12px; margin-bottom: 18px; }
  .tarjeta { flex: 1; background: #fff; border-radius: 8px; padding: 12px 16px; box-shadow: 0 1px 3px #0002; }
  .tarjeta b { display: block; font-size: 22px; color: #1f3864; }
  section { background: #fff; border-radius: 8px; padding: 16px 20px; margin-bottom: 18px; box-shadow: 0 1px 3px #0002; }
  h2 { font-size: 17px; margin: 0 0 12px; color: #2f5496; }
  form.fila { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; }
  label { font-size: 12px; color: #52606d; display: flex; flex-direction: column; gap: 3px; }
  input { padding: 7px 9px; border: 1px solid #c3cfe2; border-radius: 5px; font-size: 14px; }
  button, .boton { padding: 7px 14px; border: 0; border-radius: 5px; background: #2f5496; color: #fff; cursor: pointer; font-size: 14px; text-decoration: none; }
  .secundario { background: #8a99b0; }
  .peligro { background: #c0392b; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; }
  th, td { padding: 8px; border-bottom: 1px solid #e4e7eb; text-align: left; }
  th { background: #d9e2f3; }
  td.num { text-align: right; }
  .bajo { color: #c0392b; font-weight: bold; }
  .errores { background: #fdecea; color: #922; padding: 8px 12px; border-radius: 5px; margin-bottom: 10px; }
  footer { text-align: center; font-size: 12px; color: #7b8794; margin: 20px 0; }
</style>
</head>
<body>
<header>
  <h1>Inventario de productos</h1>
  <p>Escenario LAMP · P14 Portainer · Ismael Romero Ramos</p>
</header>
<main>
  <div class="tarjetas">
    <div class="tarjeta">Productos<b><?= (int)$resumen['n'] ?></b></div>
    <div class="tarjeta">Unidades en stock<b><?= (int)$resumen['uds'] ?></b></div>
    <div class="tarjeta">Valor del inventario<b><?= $eur($resumen['valor']) ?></b></div>
  </div>

  <section>
    <h2><?= $edit ? 'Editar producto #' . $h($edit['id']) : 'Nuevo producto' ?></h2>
    <?php if ($errores): ?>
      <div class="errores"><?= implode('<br>', array_map($h, $errores)) ?></div>
    <?php endif; ?>
    <form method="post" class="fila">
      <input type="hidden" name="accion" value="<?= $edit ? 'actualizar' : 'crear' ?>">
      <input type="hidden" name="id" value="<?= $h($edit['id'] ?? '') ?>">
      <label>Nombre <input name="nombre" required maxlength="100" value="<?= $h($edit['nombre'] ?? '') ?>"></label>
      <label>Categoría <input name="categoria" required maxlength="50" value="<?= $h($edit['categoria'] ?? '') ?>"></label>
      <label>Precio (€) <input name="precio" required inputmode="decimal" size="8" value="<?= $h($edit['precio'] ?? '') ?>"></label>
      <label>Stock <input name="stock" type="number" min="0" required style="width:80px" value="<?= $h($edit['stock'] ?? '') ?>"></label>
      <button><?= $edit ? 'Guardar cambios' : 'Añadir' ?></button>
      <?php if ($edit): ?><a class="boton secundario" href="./">Cancelar</a><?php endif; ?>
    </form>
  </section>

  <section>
    <h2>Productos</h2>
    <form method="get" class="fila" style="margin-bottom:12px">
      <label>Buscar por nombre o categoría <input name="q" value="<?= $h($q) ?>"></label>
      <button>Buscar</button>
      <?php if ($q !== ''): ?><a class="boton secundario" href="./">Ver todos</a><?php endif; ?>
    </form>
    <table>
      <tr><th>#</th><th>Nombre</th><th>Categoría</th><th>Precio</th><th>Stock</th><th>Alta</th><th></th></tr>
      <?php foreach ($productos as $r): ?>
      <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><?= $h($r['nombre']) ?></td>
        <td><?= $h($r['categoria']) ?></td>
        <td class="num"><?= $eur($r['precio']) ?></td>
        <td class="num <?= $r['stock'] < 5 ? 'bajo' : '' ?>"><?= (int)$r['stock'] ?></td>
        <td><?= $h(date('d/m/Y', strtotime($r['creado']))) ?></td>
        <td style="white-space:nowrap">
          <a class="boton secundario" href="?editar=<?= (int)$r['id'] ?>">Editar</a>
          <form method="post" style="display:inline" onsubmit="return confirm('¿Borrar este producto?')">
            <input type="hidden" name="accion" value="borrar">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="peligro">Borrar</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$productos): ?><tr><td colspan="7">No hay productos<?= $q !== '' ? ' que coincidan con la búsqueda' : '' ?>.</td></tr><?php endif; ?>
    </table>
  </section>
</main>
<footer>
  Linux <?= $h(php_uname('r')) ?> · Apache · PHP <?= PHP_VERSION ?> · MariaDB <?= $h($version) ?> · contenedor <?= $h(gethostname()) ?>
</footer>
</body>
</html>
