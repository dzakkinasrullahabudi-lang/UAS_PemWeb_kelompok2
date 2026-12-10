<?php
declare(strict_types=1);

// Menyiapkan sesi, koneksi basis data, dan helper aplikasi.
require __DIR__ . '/includes/bootstrap.php';

// Menentukan halaman yang diminta dan membatasi rute yang tersedia.
$page = (string) ($_GET['page'] ?? (user() ? 'dashboard' : 'login'));
$routes = ['dashboard', 'login', 'menu', 'users', 'sale', 'edit_sale', 'sales', 'receipt', 'daily', 'monthly', 'best'];

if (!in_array($page, $routes, true)) {
    $page = 'dashboard';
}

// Memproses seluruh perubahan data melalui POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    try {
        // Memeriksa kredensial dan membatasi percobaan masuk.
        if ($action === 'login') {
            $now = time();
            $attempt = $_SESSION['login_attempt'] ?? ['count' => 0, 'at' => $now];

            if ($now - (int) $attempt['at'] > 900) {
                $attempt = ['count' => 0, 'at' => $now];
            }

            if ((int) $attempt['count'] >= 5) {
                flash('Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
                redirect('login');
            }

            $query = $pdo->prepare('SELECT id,nama,username,password_hash,role,aktif FROM users WHERE username=? LIMIT 1');
            $query->execute([trim((string) ($_POST['username'] ?? ''))]);
            $account = $query->fetch();

            if ($account && (int) $account['aktif'] === 1 && password_verify((string) ($_POST['password'] ?? ''), $account['password_hash'])) {
                session_regenerate_id(true);
                unset($account['password_hash']);
                $_SESSION['user'] = $account;
                unset($_SESSION['login_attempt']);
                redirect('dashboard');
            }

            $attempt['count']++;
            $_SESSION['login_attempt'] = $attempt;
            flash('Username atau kata sandi tidak sesuai.');
            redirect('login');
        }

        // Mengakhiri sesi pengguna dengan permintaan yang dilindungi CSRF.
        if ($action === 'logout') {
            $_SESSION = [];

            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
            }

            session_destroy();
            header('Location: ?page=login');
            exit;
        }

        // Memastikan aksi selain login hanya dilakukan oleh pengguna terautentikasi.
        require_login();

        // Membatasi perubahan katalog, pengguna, dan transaksi kepada owner.
        if (in_array($action, ['menu_add', 'menu_update', 'menu_delete', 'user_add', 'user_update', 'user_delete', 'cancel', 'sale_update', 'sale_delete'], true)) {
            require_owner();
        }

        // Menambah atau memperbarui menu.
        if ($action === 'menu_add' || $action === 'menu_update') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['nama'] ?? ''));
            $category = trim((string) ($_POST['kategori'] ?? ''));
            $priceRaw = (string) ($_POST['harga'] ?? '');

            if ($name === '' || mb_strlen($name) > 100 || $category === '' || mb_strlen($category) > 50 || !preg_match('/^\d+(?:\.0+)?$/', $priceRaw) || (float) $priceRaw > 999999999999) {
                throw new RuntimeException('Periksa nama, kategori, dan harga.');
            }

            $price = (int) (float) $priceRaw;
            $active = isset($_POST['aktif']) ? 1 : 0;

            if ($action === 'menu_add') {
                $pdo->prepare('INSERT INTO menu(nama,kategori,harga,aktif) VALUES(?,?,?,?)')->execute([$name, $category, $price, $active]);
            } else {
                $pdo->prepare('UPDATE menu SET nama=?,kategori=?,harga=?,aktif=? WHERE id=?')->execute([$name, $category, $price, $active, $id]);
            }

            flash('Data menu berhasil disimpan.');
            redirect('menu');
        }

        // Menghapus menu yang belum pernah dipakai dalam transaksi.
        if ($action === 'menu_delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $query = $pdo->prepare('SELECT COUNT(*) FROM detail_penjualan WHERE menu_id=?');
            $query->execute([$id]);

            if ($query->fetchColumn() > 0) {
                throw new RuntimeException('Menu yang pernah terjual tidak dapat dihapus; nonaktifkan menu.');
            }

            $pdo->prepare('DELETE FROM menu WHERE id=?')->execute([$id]);
            flash('Menu dihapus.');
            redirect('menu');
        }

        // Menambah atau memperbarui akun pengguna.
        if ($action === 'user_add' || $action === 'user_update') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['nama'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $role = (string) ($_POST['role'] ?? 'kasir');
            $password = (string) ($_POST['password'] ?? '');
            $active = isset($_POST['aktif']) ? 1 : 0;

            if ($name === '' || mb_strlen($name) > 100 || !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username) || !in_array($role, ['owner', 'kasir'], true)) {
                throw new RuntimeException('Periksa nama, username, dan peran.');
            }

            if ($action === 'user_add') {
                if (strlen($password) < 8) {
                    throw new RuntimeException('Kata sandi minimal 8 karakter.');
                }

                $pdo->prepare('INSERT INTO users(nama,username,password_hash,role,aktif) VALUES(?,?,?,?,?)')->execute([
                    $name,
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    $active,
                ]);
            } else {
                if ($id === (int) user()['id'] && (!$active || $role !== 'owner')) {
                    throw new RuntimeException('Akun owner yang sedang digunakan tidak dapat dinonaktifkan atau diubah perannya.');
                }

                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new RuntimeException('Kata sandi minimal 8 karakter.');
                    }

                    $pdo->prepare('UPDATE users SET nama=?,username=?,password_hash=?,role=?,aktif=? WHERE id=?')->execute([
                        $name,
                        $username,
                        password_hash($password, PASSWORD_DEFAULT),
                        $role,
                        $active,
                        $id,
                    ]);
                } else {
                    $pdo->prepare('UPDATE users SET nama=?,username=?,role=?,aktif=? WHERE id=?')->execute([
                        $name,
                        $username,
                        $role,
                        $active,
                        $id,
                    ]);
                }
            }

            flash('Data pengguna berhasil disimpan.');
            redirect('users');
        }

        // Menghapus akun pengguna selain akun yang sedang digunakan.
        if ($action === 'user_delete') {
            $id = (int) ($_POST['id'] ?? 0);

            if ($id === (int) user()['id']) {
                throw new RuntimeException('Anda tidak dapat menghapus akun sendiri.');
            }

            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            flash('Pengguna dihapus.');
            redirect('users');
        }

        // Menyimpan transaksi baru yang dibuat oleh kasir.
        if ($action === 'sale_save') {
            if (user()['role'] !== 'kasir') {
                throw new RuntimeException('Hanya kasir yang dapat memasukkan transaksi.');
            }

            $ids = $_POST['menu_id'] ?? [];
            $quantities = $_POST['jumlah'] ?? [];

            if (!is_array($ids) || !is_array($quantities) || count($ids) < 1 || count($ids) > 50 || count($ids) !== count($quantities)) {
                throw new RuntimeException('Item transaksi tidak valid.');
            }

            $items = [];

            foreach ($ids as $index => $rawId) {
                $menuId = filter_var($rawId, FILTER_VALIDATE_INT);
                $quantity = filter_var($quantities[$index] ?? null, FILTER_VALIDATE_INT);

                if (!$menuId || $quantity === false || $quantity < 1 || $quantity > 9999) {
                    throw new RuntimeException('Menu atau jumlah tidak valid.');
                }

                $items[$menuId] = ($items[$menuId] ?? 0) + $quantity;
            }

            $pdo->beginTransaction();
            $details = [];
            $total = 0;
            $lookup = $pdo->prepare('SELECT id,nama,harga FROM menu WHERE id=? AND aktif=1 FOR UPDATE');

            foreach ($items as $menuId => $quantity) {
                $lookup->execute([$menuId]);
                $menu = $lookup->fetch();

                if (!$menu) {
                    throw new RuntimeException('Salah satu menu tidak tersedia.');
                }

                $subtotal = (int) $menu['harga'] * $quantity;
                $total += $subtotal;
                $details[] = [$menu, $quantity, $subtotal];
            }

            $paid = filter_var($_POST['bayar'] ?? null, FILTER_VALIDATE_INT);

            if ($paid === false || $paid < $total) {
                throw new RuntimeException('Pembayaran harus angka dan tidak boleh kurang dari total.');
            }

            $today = date('Ymd');
            $pdo->prepare('INSERT INTO daily_sequence(tanggal,urutan) VALUES(?,1) ON DUPLICATE KEY UPDATE urutan=urutan+1')->execute([$today]);
            $query = $pdo->prepare('SELECT urutan FROM daily_sequence WHERE tanggal=? FOR UPDATE');
            $query->execute([$today]);
            $sequence = (int) $query->fetchColumn();
            $number = 'TRX-' . $today . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
            $pdo->prepare('INSERT INTO penjualan(nomor_transaksi,kasir_id,total,bayar,kembalian) VALUES(?,?,?,?,?)')->execute([
                $number,
                user()['id'],
                $total,
                $paid,
                $paid - $total,
            ]);
            $saleId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO detail_penjualan(penjualan_id,menu_id,nama_menu_snapshot,jumlah,harga_saat_transaksi,subtotal) VALUES(?,?,?,?,?,?)');

            foreach ($details as [$menu, $quantity, $subtotal]) {
                $insert->execute([$saleId, $menu['id'], $menu['nama'], $quantity, $menu['harga'], $subtotal]);
            }

            $pdo->commit();
            flash('Transaksi tersimpan: ' . $number);
            header('Location: ?page=receipt&id=' . $saleId);
            exit;
        }

        // Memperbarui detail transaksi valid dengan snapshot historis yang terjaga.
        if ($action === 'sale_update') {
            $saleId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $ids = $_POST['menu_id'] ?? [];
            $quantities = $_POST['jumlah'] ?? [];
            $detailIds = $_POST['detail_id'] ?? [];

            if (!$saleId || !is_array($ids) || !is_array($quantities) || !is_array($detailIds) || count($ids) < 1 || count($ids) > 50 || count($ids) !== count($quantities) || count($ids) !== count($detailIds)) {
                throw new RuntimeException('Item transaksi tidak valid.');
            }

            $pdo->beginTransaction();
            $saleQuery = $pdo->prepare('SELECT id,status FROM penjualan WHERE id=? FOR UPDATE');
            $saleQuery->execute([$saleId]);
            $sale = $saleQuery->fetch();

            if (!$sale || $sale['status'] !== 'valid') {
                throw new RuntimeException('Hanya transaksi valid yang dapat diubah.');
            }

            $oldQuery = $pdo->prepare('SELECT id,menu_id,nama_menu_snapshot,jumlah,harga_saat_transaksi,subtotal FROM detail_penjualan WHERE penjualan_id=? FOR UPDATE');
            $oldQuery->execute([$saleId]);
            $oldDetails = [];

            foreach ($oldQuery->fetchAll() as $oldDetail) {
                $oldDetails[(int) $oldDetail['id']] = $oldDetail;
            }

            $usedDetails = [];
            $details = [];
            $total = 0;
            $menuLookup = $pdo->prepare('SELECT id,nama,harga FROM menu WHERE id=? AND aktif=1 FOR UPDATE');

            foreach ($ids as $index => $rawId) {
                $rawQuantity = $quantities[$index] ?? null;
                $rawDetailId = $detailIds[$index] ?? null;

                if (!is_scalar($rawId) || !is_scalar($rawQuantity) || !is_scalar($rawDetailId)) {
                    throw new RuntimeException('Menu atau jumlah tidak valid.');
                }

                $menuId = filter_var($rawId, FILTER_VALIDATE_INT);
                $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
                $rawDetailId = (string) $rawDetailId;
                $detailId = $rawDetailId === '' ? null : filter_var($rawDetailId, FILTER_VALIDATE_INT);

                if (!$menuId || $quantity === false || $quantity < 1 || $quantity > 9999 || ($rawDetailId !== '' && !$detailId)) {
                    throw new RuntimeException('Menu atau jumlah tidak valid.');
                }

                if ($detailId !== null) {
                    if (!isset($oldDetails[$detailId]) || isset($usedDetails[$detailId])) {
                        throw new RuntimeException('Rincian transaksi tidak valid.');
                    }

                    $usedDetails[$detailId] = true;
                    $oldDetail = $oldDetails[$detailId];

                    if ((int) $oldDetail['menu_id'] === $menuId) {
                        $menu = [
                            'id' => $oldDetail['menu_id'],
                            'nama' => $oldDetail['nama_menu_snapshot'],
                            'harga' => $oldDetail['harga_saat_transaksi'],
                        ];
                    } else {
                        $menuLookup->execute([$menuId]);
                        $menu = $menuLookup->fetch();

                        if (!$menu) {
                            throw new RuntimeException('Menu baru harus aktif dan tersedia.');
                        }
                    }
                } else {
                    $menuLookup->execute([$menuId]);
                    $menu = $menuLookup->fetch();

                    if (!$menu) {
                        throw new RuntimeException('Menu baru harus aktif dan tersedia.');
                    }
                }

                $subtotal = (int) $menu['harga'] * $quantity;
                $total += $subtotal;
                $details[] = [$menu, $quantity, $subtotal];
            }

            $paid = filter_var($_POST['bayar'] ?? null, FILTER_VALIDATE_INT);

            if ($paid === false || $paid < $total) {
                throw new RuntimeException('Pembayaran harus angka dan tidak boleh kurang dari total.');
            }

            $pdo->prepare('DELETE FROM detail_penjualan WHERE penjualan_id=?')->execute([$saleId]);
            $pdo->prepare('UPDATE penjualan SET total=?,bayar=?,kembalian=? WHERE id=?')->execute([
                $total,
                $paid,
                $paid - $total,
                $saleId,
            ]);
            $insert = $pdo->prepare('INSERT INTO detail_penjualan(penjualan_id,menu_id,nama_menu_snapshot,jumlah,harga_saat_transaksi,subtotal) VALUES(?,?,?,?,?,?)');

            foreach ($details as [$menu, $quantity, $subtotal]) {
                $insert->execute([$saleId, $menu['id'], $menu['nama'], $quantity, $menu['harga'], $subtotal]);
            }

            $pdo->commit();
            flash('Transaksi berhasil diperbarui.');
            redirect('sales');
        }

        // Menghapus detail dan header transaksi secara atomik.
        if ($action === 'sale_delete') {
            $saleId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

            if (!$saleId) {
                throw new RuntimeException('Transaksi tidak valid.');
            }

            $pdo->beginTransaction();
            $saleQuery = $pdo->prepare('SELECT id FROM penjualan WHERE id=? FOR UPDATE');
            $saleQuery->execute([$saleId]);

            if (!$saleQuery->fetch()) {
                throw new RuntimeException('Transaksi tidak ditemukan.');
            }

            $pdo->prepare('DELETE FROM detail_penjualan WHERE penjualan_id=?')->execute([$saleId]);
            $pdo->prepare('DELETE FROM penjualan WHERE id=?')->execute([$saleId]);
            $pdo->commit();
            flash('Transaksi berhasil dihapus.');
            redirect('sales');
        }

        // Membatalkan transaksi valid tanpa menghapus riwayatnya.
        if ($action === 'cancel') {
            $id = (int) ($_POST['id'] ?? 0);
            $reason = trim((string) ($_POST['alasan'] ?? ''));

            if ($reason === '' || mb_strlen($reason) > 255) {
                throw new RuntimeException('Alasan pembatalan wajib diisi (maksimal 255 karakter).');
            }

            $pdo->prepare("UPDATE penjualan SET status='dibatalkan',dibatalkan_oleh=?,alasan_batal=? WHERE id=? AND status='valid'")->execute([
                user()['id'],
                $reason,
                $id,
            ]);
            flash('Transaksi dibatalkan; riwayat tetap tersimpan.');
            redirect('sales');
        }
    } catch (Throwable $error) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
            $message = 'Data duplikat atau masih digunakan oleh transaksi.';
        } else {
            $message = $error instanceof RuntimeException
                ? $error->getMessage()
                : 'Terjadi kesalahan. Silakan periksa data dan coba lagi.';
        }

        flash($message);

        // Mengembalikan pengguna ke halaman formulir yang memulai aksi.
        $returnPage = match ($action) {
            'login' => 'login',
            'menu_add', 'menu_update', 'menu_delete' => 'menu',
            'user_add', 'user_update', 'user_delete' => 'users',
            'sale_save' => 'sale',
            'sale_update' => 'edit_sale&id=' . (int) ($_POST['id'] ?? 0),
            'sale_delete', 'cancel' => 'sales',
            default => user() ? 'dashboard' : 'login',
        };
        header('Location: ?page=' . $returnPage);
        exit;
    }
}

// Memeriksa autentikasi dan akses halaman setelah POST diproses.
if ($page === 'login' && user()) {
    redirect('dashboard');
}

if ($page !== 'login') {
    require_login();
}

if (in_array($page, ['menu', 'users', 'daily', 'monthly', 'best', 'edit_sale'], true)) {
    require_owner();
}

// Menampilkan pesan sekali dan menyediakan helper tampilan.
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function field(string $label, string $name, string $value = '', string $type = 'text', string $extra = ''): string
{
    $required = str_contains($extra, 'data-optional') ? '' : ' required';
    return '<label>' . e($label) . '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '" ' . $extra . $required . '></label>';
}

// Membuka kerangka halaman dan navigasi sesuai peran.
function begin_page(string $title): void
{
    global $flash;
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' · Es Teler Khalisa</title><link rel="stylesheet" href="assets/css/style.css"></head><body>';

    if (user()) {
        echo '<header><a class="brand" href="?page=dashboard">Es Teler Khalisa</a><nav><a href="?page=dashboard">Dashboard</a> ';

        if (user()['role'] === 'owner') {
            echo '<a href="?page=menu">Menu</a><a href="?page=users">Pengguna</a><a href="?page=sales">Transaksi</a><a href="?page=daily">Harian</a><a href="?page=monthly">Bulanan</a><a href="?page=best">Menu terlaris</a>';
        } else {
            echo '<a href="?page=sale">Transaksi baru</a><a href="?page=sales">Transaksi saya</a>';
        }

        echo '<form method="post" class="inline">' . post_token() . '<input type="hidden" name="action" value="logout"><button class="link">Keluar</button></form></nav></header><main>';
    } else {
        echo '<main class="auth">';
    }

    if ($flash) {
        echo '<div class="notice">' . e($flash) . '</div>';
    }

    echo '<h1>' . e($title) . '</h1>';
}

// Menutup halaman dengan JavaScript yang telah tersedia.
function end_page(): void
{
    echo '</main><script src="assets/js/app.js"></script></body></html>';
}

// Membuat tabel dengan nilai sel yang telah disiapkan dan di-escape pemanggil.
function table(array $heads, array $rows): void
{
    echo '<div class="table-wrap"><table><thead><tr>';

    foreach ($heads as $head) {
        echo '<th>' . e($head) . '</th>';
    }

    echo '</tr></thead><tbody>';

    if (!$rows) {
        echo '<tr><td colspan="' . count($heads) . '">Belum ada data.</td></tr>';
    }

    foreach ($rows as $row) {
        echo '<tr>';

        foreach ($row as $cell) {
            echo '<td>' . $cell . '</td>';
        }

        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

// Menampilkan halaman aplikasi berdasarkan rute aktif.
switch ($page) {
    case 'login':
        begin_page('Masuk');
        echo '<form method="post" class="card">' . post_token() . '<input type="hidden" name="action" value="login">'
            . field('Username', 'username', '', 'text', 'autocomplete="username"')
            . field('Kata sandi', 'password', '', 'password', 'autocomplete="current-password"')
            . '<button>Masuk</button></form>';
        break;

    case 'dashboard':
        begin_page('Dashboard');
        $today = date('Y-m-d');
        $query = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM penjualan WHERE status='valid' AND DATE(tanggal)=?");
        $query->execute([$today]);
        echo '<div class="cards"><section><span>Omzet hari ini</span><strong>' . money($query->fetchColumn()) . '</strong></section>';
        $query = $pdo->query("SELECT COUNT(*) FROM penjualan WHERE status='valid' AND DATE(tanggal)=CURDATE()");
        echo '<section><span>Transaksi valid hari ini</span><strong>' . e($query->fetchColumn()) . '</strong></section></div>';
        echo '<p>Halo, ' . e(user()['nama']) . '. ' . (user()['role'] === 'owner' ? 'Gunakan menu Laporan untuk ringkasan penjualan.' : 'Catat transaksi baru atau buka daftar transaksi hari ini.') . '</p>';
        break;

    case 'menu':
        begin_page('Kelola Menu');
        $search = trim((string) ($_GET['q'] ?? ''));
        $edit = null;

        if (isset($_GET['edit'])) {
            $query = $pdo->prepare('SELECT * FROM menu WHERE id=?');
            $query->execute([(int) $_GET['edit']]);
            $edit = $query->fetch();
        }

        echo '<form method="post" class="card grid">' . post_token()
            . '<input type="hidden" name="action" value="' . ($edit ? 'menu_update' : 'menu_add') . '">'
            . '<input type="hidden" name="id" value="' . e($edit['id'] ?? '') . '">'
            . field('Nama menu', 'nama', $edit['nama'] ?? '')
            . field('Kategori', 'kategori', $edit['kategori'] ?? '')
            . field('Harga (rupiah)', 'harga', (string) ($edit['harga'] ?? ''), 'number', 'min="0" step="1"')
            . '<label class="check"><input type="checkbox" name="aktif" ' . (!$edit || $edit['aktif'] ? 'checked' : '') . '> Aktif</label><button>Simpan menu</button></form>';

        echo '<form method="get" class="filters"><input type="hidden" name="page" value="menu">'
            . field('Cari nama atau kategori', 'q', $search)
            . '<button>Cari</button><a href="?page=menu">Reset</a></form>';

        if ($search === '') {
            $list = $pdo->query('SELECT * FROM menu ORDER BY id DESC')->fetchAll();
        } else {
            $query = $pdo->prepare('SELECT * FROM menu WHERE nama LIKE ? OR kategori LIKE ? ORDER BY id DESC');
            $term = '%' . $search . '%';
            $query->execute([$term, $term]);
            $list = $query->fetchAll();
        }

        $rows = [];

        foreach ($list as $menu) {
            $deleteForm = '<form method="post" class="inline">' . post_token()
                . '<input type="hidden" name="action" value="menu_delete">'
                . '<input type="hidden" name="id" value="' . e($menu['id']) . '">'
                . '<button class="danger" data-confirm="Hapus menu ini?">Hapus</button></form>';
            $rows[] = [
                e($menu['nama']),
                e($menu['kategori']),
                money($menu['harga']),
                $menu['aktif'] ? 'Aktif' : 'Nonaktif',
                '<a href="?page=menu&amp;edit=' . e($menu['id']) . '">Ubah</a> ' . $deleteForm,
            ];
        }

        table(['Nama', 'Kategori', 'Harga', 'Status', 'Aksi'], $rows);
        break;

    case 'users':
        begin_page('Kelola Pengguna');
        $search = trim((string) ($_GET['q'] ?? ''));
        $edit = null;

        if (isset($_GET['edit'])) {
            $query = $pdo->prepare('SELECT id,nama,username,role,aktif FROM users WHERE id=?');
            $query->execute([(int) $_GET['edit']]);
            $edit = $query->fetch();
        }

        echo '<form method="post" class="card grid">' . post_token()
            . '<input type="hidden" name="action" value="' . ($edit ? 'user_update' : 'user_add') . '">'
            . '<input type="hidden" name="id" value="' . e($edit['id'] ?? '') . '">'
            . field('Nama', 'nama', $edit['nama'] ?? '')
            . field('Username', 'username', $edit['username'] ?? '')
            . field($edit ? 'Kata sandi baru (kosongkan jika tetap)' : 'Kata sandi', 'password', '', 'password', $edit ? 'data-optional minlength="8"' : 'minlength="8"')
            . '<label>Peran<select name="role"><option value="kasir" ' . (($edit['role'] ?? '') === 'kasir' ? 'selected' : '') . '>Kasir</option>'
            . '<option value="owner" ' . (($edit['role'] ?? '') === 'owner' ? 'selected' : '') . '>Owner</option></select></label>'
            . '<label class="check"><input type="checkbox" name="aktif" ' . (!$edit || $edit['aktif'] ? 'checked' : '') . '> Aktif</label><button>Simpan pengguna</button></form>';

        echo '<form method="get" class="filters"><input type="hidden" name="page" value="users">'
            . field('Cari nama atau username', 'q', $search)
            . '<button>Cari</button><a href="?page=users">Reset</a></form>';

        if ($search === '') {
            $list = $pdo->query('SELECT id,nama,username,role,aktif FROM users ORDER BY id')->fetchAll();
        } else {
            $query = $pdo->prepare('SELECT id,nama,username,role,aktif FROM users WHERE nama LIKE ? OR username LIKE ? ORDER BY id');
            $term = '%' . $search . '%';
            $query->execute([$term, $term]);
            $list = $query->fetchAll();
        }

        $rows = [];

        foreach ($list as $account) {
            $deleteForm = '<form method="post" class="inline">' . post_token()
                . '<input type="hidden" name="action" value="user_delete">'
                . '<input type="hidden" name="id" value="' . e($account['id']) . '">'
                . '<button class="danger" data-confirm="Hapus pengguna?">Hapus</button></form>';
            $rows[] = [
                e($account['nama']),
                e($account['username']),
                e($account['role']),
                $account['aktif'] ? 'Aktif' : 'Nonaktif',
                '<a href="?page=users&amp;edit=' . e($account['id']) . '">Ubah</a> ' . $deleteForm,
            ];
        }

        table(['Nama', 'Username', 'Peran', 'Status', 'Aksi'], $rows);
        break;

    case 'sale':
        if (user()['role'] !== 'kasir') {
            http_response_code(403);
            exit('Akses tidak diizinkan.');
        }

        begin_page('Input Transaksi');
        $menus = $pdo->query('SELECT id,nama,harga FROM menu WHERE aktif=1 ORDER BY nama')->fetchAll();
        $options = '';

        foreach ($menus as $menu) {
            $options .= '<option value="' . e($menu['id']) . '" data-price="' . e($menu['harga']) . '">' . e($menu['nama']) . ' — ' . money($menu['harga']) . '</option>';
        }

        echo '<form method="post" class="card" id="sale-form">' . post_token()
            . '<input type="hidden" name="action" value="sale_save"><div id="items">'
            . '<div class="sale-row"><select name="menu_id[]" required>' . $options . '</select>'
            . '<input type="number" name="jumlah[]" min="1" value="1" required>'
            . '<button type="button" class="secondary remove">Hapus</button></div></div>'
            . '<button type="button" id="add-row" class="secondary">Tambah item</button>'
            . '<p>Total estimasi: <strong id="total">Rp 0</strong></p>'
            . field('Bayar (rupiah)', 'bayar', '', 'number', 'min="0" step="1" required')
            . '<button>Simpan transaksi</button></form>';
        break;

    case 'edit_sale':
        $saleId = (int) ($_GET['id'] ?? 0);
        $query = $pdo->prepare("SELECT p.*,u.nama kasir FROM penjualan p JOIN users u ON u.id=p.kasir_id WHERE p.id=? AND p.status='valid'");
        $query->execute([$saleId]);
        $sale = $query->fetch();

        if (!$sale) {
            http_response_code(404);
            exit('Transaksi tidak ditemukan.');
        }

        $query = $pdo->prepare('SELECT * FROM detail_penjualan WHERE penjualan_id=? ORDER BY id');
        $query->execute([$saleId]);
        $saleDetails = $query->fetchAll();
        $menus = $pdo->query('SELECT id,nama,harga FROM menu WHERE aktif=1 ORDER BY nama')->fetchAll();
        begin_page('Ubah Transaksi');

        echo '<p>Nomor: ' . e($sale['nomor_transaksi']) . '<br>Tanggal: ' . e($sale['tanggal']) . '<br>Kasir: '
            . e($sale['kasir']) . '</p>';

        if (!$saleDetails) {
            echo '<div class="notice">Transaksi ini tidak memiliki rincian yang dapat diubah.</div>';
            break;
        }

        echo '<form method="post" class="card" id="sale-form">' . post_token()
            . '<input type="hidden" name="action" value="sale_update">'
            . '<input type="hidden" name="id" value="' . e($sale['id']) . '"><div id="items">';

        foreach ($saleDetails as $detail) {
            echo '<div class="sale-row"><input type="hidden" name="detail_id[]" value="' . e($detail['id']) . '">'
                . '<select name="menu_id[]" required>';

            echo '<option value="' . e($detail['menu_id']) . '" data-price="' . e((int) $detail['harga_saat_transaksi']) . '">'
                . e($detail['nama_menu_snapshot']) . ' — ' . money($detail['harga_saat_transaksi']) . '</option>';

            foreach ($menus as $menu) {
                if ((int) $menu['id'] === (int) $detail['menu_id']) {
                    continue;
                }

                echo '<option value="' . e($menu['id']) . '" data-price="' . e($menu['harga']) . '">'
                    . e($menu['nama']) . ' — ' . money($menu['harga']) . '</option>';
            }

            echo '</select><input type="number" name="jumlah[]" min="1" max="9999" value="' . e($detail['jumlah']) . '" required>'
                . '<button type="button" class="secondary remove">Hapus</button></div>';
        }

        $options = '';

        foreach ($menus as $menu) {
            $options .= '<option value="' . e($menu['id']) . '" data-price="' . e($menu['harga']) . '">'
                . e($menu['nama']) . ' — ' . money($menu['harga']) . '</option>';
        }

        echo '</div><template id="new-item-options"><select>' . $options . '</select></template>'
            . '<button type="button" id="add-row" class="secondary">Tambah item</button>'
            . '<p>Total estimasi: <strong id="total">Rp 0</strong></p>'
            . field('Bayar (rupiah)', 'bayar', (string) $sale['bayar'], 'number', 'min="0" step="1"')
            . '<button>Simpan perubahan</button></form>';
        break;

    case 'sales':
        begin_page('Daftar Transaksi');

        if (user()['role'] === 'owner') {
            $rows = $pdo->query('SELECT p.*,u.nama FROM penjualan p JOIN users u ON u.id=p.kasir_id ORDER BY p.tanggal DESC LIMIT 300')->fetchAll();
        } else {
            $query = $pdo->prepare('SELECT p.*,u.nama FROM penjualan p JOIN users u ON u.id=p.kasir_id WHERE p.kasir_id=? AND DATE(p.tanggal)=CURDATE() ORDER BY p.tanggal DESC');
            $query->execute([user()['id']]);
            $rows = $query->fetchAll();
        }

        $output = [];

        foreach ($rows as $sale) {
            $actions = '<a href="?page=receipt&amp;id=' . e($sale['id']) . '">Nota</a>';

            if (user()['role'] === 'owner') {
                $actions = '<div>' . $actions;

                if ($sale['status'] === 'valid') {
                    $actions .= ' <a href="?page=edit_sale&amp;id=' . e($sale['id']) . '">Ubah</a>';
                }

                $actions .= '</div>';

                if ($sale['status'] === 'valid') {
                    $actions .= '<details><summary>Batalkan</summary><form method="post">' . post_token()
                        . '<input type="hidden" name="action" value="cancel">'
                        . '<input type="hidden" name="id" value="' . e($sale['id']) . '">'
                        . '<input name="alasan" maxlength="255" placeholder="Alasan pembatalan" required>'
                        . '<button class="danger">Konfirmasi batal</button></form></details>';
                }

                $actions .= '<div><form method="post" class="inline">' . post_token()
                    . '<input type="hidden" name="action" value="sale_delete">'
                    . '<input type="hidden" name="id" value="' . e($sale['id']) . '">'
                    . '<button class="danger" data-confirm="Hapus transaksi ini secara permanen?">Hapus</button></form></div>';
            }

            $output[] = [
                e($sale['nomor_transaksi']),
                e($sale['tanggal']),
                e($sale['nama']),
                money($sale['total']),
                e($sale['status']),
                $actions,
            ];
        }

        table(['Nomor', 'Tanggal', 'Kasir', 'Total', 'Status', 'Aksi'], $output);
        break;

    case 'receipt':
        $id = (int) ($_GET['id'] ?? 0);
        $query = $pdo->prepare('SELECT p.*,u.nama kasir FROM penjualan p JOIN users u ON u.id=p.kasir_id WHERE p.id=?');
        $query->execute([$id]);
        $sale = $query->fetch();

        if (!$sale || (user()['role'] === 'kasir' && ((int) $sale['kasir_id'] !== (int) user()['id'] || substr($sale['tanggal'], 0, 10) !== date('Y-m-d')))) {
            http_response_code(404);
            exit('Nota tidak ditemukan.');
        }

        begin_page('Nota Transaksi');
        echo '<article class="receipt"><h2>Es Teler Khalisa</h2><p>Kota Gorontalo</p><hr><p>No: ' . e($sale['nomor_transaksi'])
            . '<br>Tanggal: ' . e($sale['tanggal']) . '<br>Kasir: ' . e($sale['kasir']) . '</p>';
        $query = $pdo->prepare('SELECT * FROM detail_penjualan WHERE penjualan_id=?');
        $query->execute([$id]);
        $items = $query->fetchAll();
        $output = [];

        foreach ($items as $item) {
            $output[] = [
                e($item['nama_menu_snapshot']),
                e($item['jumlah']) . ' × ' . money($item['harga_saat_transaksi']),
                money($item['subtotal']),
            ];
        }

        table(['Menu', 'Jumlah × Harga', 'Subtotal'], $output);
        echo '<p>Total: <strong>' . money($sale['total']) . '</strong><br>Bayar: ' . money($sale['bayar'])
            . '<br>Kembali: ' . money($sale['kembalian']) . '</p>';

        if ($sale['status'] === 'dibatalkan') {
            echo '<p class="danger-text">DIBATALKAN — ' . e($sale['alasan_batal']) . '</p>';
        }

        echo '<button onclick="window.print()">Cetak nota</button></article>';
        break;

    case 'daily':
    case 'monthly':
    case 'best':
        begin_page($page === 'daily' ? 'Laporan Harian' : ($page === 'monthly' ? 'Laporan Bulanan' : 'Menu Terlaris'));
        $defaultFrom = $page === 'daily' ? date('Y-m-d') : date('Y-m-01');
        $from = (string) ($_GET['dari'] ?? $defaultFrom);
        $to = (string) ($_GET['sampai'] ?? date('Y-m-d'));
        $cashier = (int) ($_GET['kasir'] ?? 0);

        if (!valid_date($from)) {
            $from = $defaultFrom;
        }

        if (!valid_date($to)) {
            $to = date('Y-m-d');
        }

        if ($page === 'monthly') {
            $from = substr($from, 0, 7) . '-01';
            $to = date('Y-m-t', strtotime($to));
        }

        $users = $pdo->query("SELECT id,nama FROM users WHERE role='kasir' ORDER BY nama")->fetchAll();
        echo '<form method="get" class="filters"><input type="hidden" name="page" value="' . e($page) . '">'
            . field('Dari', 'dari', $from, 'date')
            . field('Sampai', 'sampai', $to, 'date')
            . '<label>Kasir<select name="kasir"><option value="0">Semua kasir</option>';

        foreach ($users as $account) {
            echo '<option value="' . e($account['id']) . '" ' . ($cashier === (int) $account['id'] ? 'selected' : '') . '>'
                . e($account['nama']) . '</option>';
        }

        echo '</select></label><button>Tampilkan</button><button type="button" onclick="window.print()" class="secondary">Cetak</button></form>';
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $filter = "p.status='valid' AND p.tanggal BETWEEN ? AND ?";

        if ($cashier) {
            $filter .= ' AND p.kasir_id=?';
            $params[] = $cashier;
        }

        if ($page === 'best') {
            $sql = 'SELECT d.nama_menu_snapshot,SUM(d.jumlah) jumlah,SUM(d.subtotal) omzet FROM detail_penjualan d JOIN penjualan p ON p.id=d.penjualan_id WHERE '
                . $filter . ' GROUP BY d.nama_menu_snapshot ORDER BY jumlah DESC,omzet DESC';
            $query = $pdo->prepare($sql);
            $query->execute($params);
            $output = [];

            foreach ($query->fetchAll() as $item) {
                $output[] = [e($item['nama_menu_snapshot']), e($item['jumlah']), money($item['omzet'])];
            }

            table(['Menu', 'Jumlah terjual', 'Omzet'], $output);
        } else {
            $sql = 'SELECT p.nomor_transaksi,p.tanggal,u.nama,p.total FROM penjualan p JOIN users u ON u.id=p.kasir_id WHERE '
                . $filter . ' ORDER BY p.tanggal DESC';
            $query = $pdo->prepare($sql);
            $query->execute($params);
            $all = $query->fetchAll();
            $sum = 0;
            $output = [];

            foreach ($all as $item) {
                $sum += (float) $item['total'];
                $output[] = [
                    e($item['nomor_transaksi']),
                    e($item['tanggal']),
                    e($item['nama']),
                    money($item['total']),
                ];
            }

            echo '<div class="summary">Jumlah transaksi: ' . count($all) . ' · Total omzet: <strong>' . money($sum) . '</strong></div>';
            table(['Nomor', 'Tanggal', 'Kasir', 'Total'], $output);
        }
        break;
}

// Mengakhiri render halaman.
end_page();
