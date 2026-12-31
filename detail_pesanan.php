<?php
session_start();
require_once 'koneksi.php';

if (!isset($koneksi) && isset($conn)) {
    $koneksi = $conn;
}
if (!isset($koneksi) && isset($mysqli)) {
    $koneksi = $mysqli;
}
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    die("Koneksi database tidak ditemukan. Periksa koneksi.php");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$koneksi->set_charset('utf8mb4');

function aman($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function rupiah($v) {
    return 'Rp ' . number_format((float)$v, 0, ',', '.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$filter_pesanan = strtoupper(trim((string)($_GET['id_pesanan'] ?? '')));

$input = [
    'id_detail'         => '',
    'id_pesanan'        => $filter_pesanan,
    'id_layanan'        => '',
    'keterangan_desain' => '',
    'jumlah'            => '1',
    'tarif'             => ''
];
$message = '';
$edit = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = strtoupper(trim((string)($_POST['id_detail'] ?? '')));

    try {
        if ($id === '' || strlen($id) > 5) {
            throw new RuntimeException('ID detail tidak valid (maksimal 5 karakter).');
        }

        if ($aksi === 'delete') {
            $stmt = $koneksi->prepare('DELETE FROM tbl_detail_pesanan_012 WHERE id_detail = ?');
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $stmt->close();

            $loc = 'detail_pesanan.php?success=3';
            if ($filter_pesanan !== '') {
                $loc .= '&id_pesanan=' . urlencode($filter_pesanan);
            }
            header('Location: ' . $loc);
            exit;
        }

        if (!in_array($aksi, ['create', 'update'], true)) {
            throw new RuntimeException('Aksi tidak valid.');
        }

        $edit = $aksi === 'update';
        foreach ($input as $k => $v) {
            $input[$k] = trim((string)($_POST[$k] ?? ''));
        }

        $pes = strtoupper($input['id_pesanan']);
        $lay = strtoupper($input['id_layanan']);
        $ket = $input['keterangan_desain'];
        $jumlah = filter_var($input['jumlah'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647]
        ]);

        if (
            $pes === '' || strlen($pes) > 4 ||
            $lay === '' || strlen($lay) > 4 ||
            $ket === '' || mb_strlen($ket) > 200 ||
            $jumlah === false
        ) {
            throw new RuntimeException('Lengkapi data dengan benar (jumlah minimal 1, keterangan maks 200 karakter).');
        }

        $stmt = $koneksi->prepare('SELECT tarif FROM tbl_layanan_012 WHERE id_layanan = ?');
        $stmt->bind_param('s', $lay);
        $stmt->execute();
        $master = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$master) {
            throw new RuntimeException('Layanan tidak ditemukan.');
        }

        $tarif = (float)$master['tarif'];

        if ($edit) {
            $stmt = $koneksi->prepare('SELECT id_detail FROM tbl_detail_pesanan_012 WHERE id_detail = ?');
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $lama = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$lama) {
                throw new RuntimeException('Detail pesanan tidak ditemukan.');
            }
        }

        if ($tarif < 0 || $tarif > 99999999.99) {
            throw new RuntimeException('Tarif layanan tidak valid.');
        }

        if ($edit) {
            $stmt = $koneksi->prepare(
                'UPDATE tbl_detail_pesanan_012
                 SET id_pesanan = ?, id_layanan = ?, keterangan_desain = ?, jumlah = ?, tarif = ?
                 WHERE id_detail = ?'
            );
            $stmt->bind_param('sssids', $pes, $lay, $ket, $jumlah, $tarif, $id);
        } else {
            $stmt = $koneksi->prepare(
                'INSERT INTO tbl_detail_pesanan_012
                 (id_detail, id_pesanan, id_layanan, keterangan_desain, jumlah, tarif)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('ssssid', $id, $pes, $lay, $ket, $jumlah, $tarif);
        }

        $stmt->execute();
        $stmt->close();

        $loc = 'detail_pesanan.php?success=' . ($edit ? '2' : '1');
        if ($filter_pesanan !== '') {
            $loc .= '&id_pesanan=' . urlencode($filter_pesanan);
        }
        header('Location: ' . $loc);
        exit;
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $message = match ($e->getCode()) {
            1062 => 'ID detail sudah terdaftar.',
            1452 => 'ID pesanan atau ID layanan tidak ditemukan.',
            1451 => 'Data masih digunakan pada tabel lain.',
            default => 'Operasi database gagal.'
        };
    } catch (RuntimeException $e) {
        $message = $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $stmt = $koneksi->prepare(
        'SELECT d.id_detail, d.id_pesanan, d.id_layanan, d.keterangan_desain, d.jumlah, d.tarif
         FROM tbl_detail_pesanan_012 d
         WHERE d.id_detail = ?'
    );
    $id_edit = trim((string)$_GET['edit']);
    $stmt->bind_param('s', $id_edit);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($data) {
        $input = [
            'id_detail'         => (string)$data['id_detail'],
            'id_pesanan'        => (string)$data['id_pesanan'],
            'id_layanan'        => (string)$data['id_layanan'],
            'keterangan_desain' => (string)$data['keterangan_desain'],
            'jumlah'            => (string)$data['jumlah'],
            'tarif'             => (string)$data['tarif']
        ];
        $edit = true;
    } else {
        $message = 'Detail pesanan tidak ditemukan.';
    }
}

$pesanan = $koneksi->query(
    'SELECT p.id_pesanan, pl.nama_pelanggan
     FROM tbl_pesanan_012 p
     LEFT JOIN tbl_pelanggan_012 pl ON pl.id_pelanggan = p.id_pelanggan
     ORDER BY p.id_pesanan'
)->fetch_all(MYSQLI_ASSOC);

$layanan = $koneksi->query(
    'SELECT id_layanan, nama_layanan, tarif
     FROM tbl_layanan_012
     ORDER BY nama_layanan'
)->fetch_all(MYSQLI_ASSOC);

if ($filter_pesanan !== '') {
    $stmt = $koneksi->prepare(
        'SELECT d.id_detail, d.id_pesanan, d.id_layanan, d.keterangan_desain, d.jumlah, d.tarif,
                pl.nama_pelanggan, l.nama_layanan,
                (CAST(d.jumlah AS DECIMAL(20,0)) * d.tarif) AS subtotal
         FROM tbl_detail_pesanan_012 d
         LEFT JOIN tbl_pesanan_012 p ON p.id_pesanan = d.id_pesanan
         LEFT JOIN tbl_pelanggan_012 pl ON pl.id_pelanggan = p.id_pelanggan
         LEFT JOIN tbl_layanan_012 l ON l.id_layanan = d.id_layanan
         WHERE d.id_pesanan = ?
         ORDER BY d.id_detail'
    );
    $stmt->bind_param('s', $filter_pesanan);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
} else {
    $result = $koneksi->query(
        'SELECT d.id_detail, d.id_pesanan, d.id_layanan, d.keterangan_desain, d.jumlah, d.tarif,
                pl.nama_pelanggan, l.nama_layanan,
                (CAST(d.jumlah AS DECIMAL(20,0)) * d.tarif) AS subtotal
         FROM tbl_detail_pesanan_012 d
         LEFT JOIN tbl_pesanan_012 p ON p.id_pesanan = d.id_pesanan
         LEFT JOIN tbl_pelanggan_012 pl ON pl.id_pelanggan = p.id_pelanggan
         LEFT JOIN tbl_layanan_012 l ON l.id_layanan = d.id_layanan
         ORDER BY d.id_detail'
    );
}

$success = $_GET['success'] ?? '';
$pesan_sukses = [
    '1' => 'Data berhasil ditambahkan!',
    '2' => 'Data berhasil diperbarui!',
    '3' => 'Data berhasil dihapus!'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan - Bordir Kreatif</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
       href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Nunito:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <link rel="stylesheet" href="CSS/style.css">
</head>
<body>
    <header>
        <div class="logo">Bordir Kreatif</div>
        <nav>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="kategori.php">Data Kategori</a></li>
                <li><a href="layanan.php">Data Layanan</a></li>
                <li><a href="pelanggan.php">Data Pelanggan</a></li>
                <li><a href="pesanan.php">Data Pesanan</a></li>
                <li><a href="detail_pesanan.php" class="nav-link active">Detail Pesanan</a></li>
                <li><a href="pembayaran.php">Data Pembayaran</a></li>
            </ul>
        </nav>
    </header>

    <div class="sidebar">
        <h2>🧵 BORDIR</h2>
        <a href="index.php">🏠 Dashboard</a>
        <a href="kategori.php">🏷️ Data Kategori</a>
        <a href="layanan.php">🪡 Data Layanan</a>
        <a href="pelanggan.php">👤 Data Pelanggan</a>
        <a href="pesanan.php">🧾 Data Pesanan</a>
        <a href="detail_pesanan.php" class="active">📄 Detail Pesanan</a>
        <a href="pembayaran.php">💳 Data Pembayaran</a>
    </div>

    <div class="container">
        <h2>📄 Detail Pesanan</h2>

        <?php if ($message !== ''): ?>
            <div class="alert error"><?= aman($message) ?></div>
        <?php endif; ?>

        <?php if (isset($pesan_sukses[$success])): ?>
            <div class="alert success"><?= aman($pesan_sukses[$success]) ?></div>
        <?php endif; ?>

        <?php if (!$pesanan || !$layanan): ?>
            <div class="alert error">Isi data pesanan dan layanan terlebih dahulu.</div>
        <?php endif; ?>

        <form method="POST" action="detail_pesanan.php<?= $filter_pesanan !== '' ? '?id_pesanan=' . urlencode($filter_pesanan) : '' ?>">
            <h3><?= $edit ? '✏️ Edit Detail Pesanan' : '➕ Tambah Detail Pesanan' ?></h3>
            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="aksi" value="<?= $edit ? 'update' : 'create' ?>">

            <label>ID Detail:</label>
            <input type="text" name="id_detail" maxlength="5" placeholder="Contoh: DT001"
                   value="<?= aman($input['id_detail']) ?>" <?= $edit ? 'readonly' : '' ?> required>

            <label for="id_pesanan">Pesanan:</label>
            <select id="id_pesanan" name="id_pesanan" required>
                <option value="">-- Pilih Pesanan --</option>
                <?php foreach ($pesanan as $p): ?>
                    <option value="<?= aman($p['id_pesanan']) ?>"
                        <?= $input['id_pesanan'] === $p['id_pesanan'] ? 'selected' : '' ?>>
                        <?= aman($p['id_pesanan'] . ' - ' . ($p['nama_pelanggan'] ?? 'Pelanggan tidak tersedia')) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="id_layanan">Layanan:</label>
            <select id="id_layanan" name="id_layanan" required>
                <option value="">-- Pilih Layanan --</option>
                <?php foreach ($layanan as $l): ?>
                    <option value="<?= aman($l['id_layanan']) ?>"
                            data-tarif="<?= aman($l['tarif'] ?? '') ?>"
                        <?= $input['id_layanan'] === $l['id_layanan'] ? 'selected' : '' ?>>
                        <?= aman($l['id_layanan'] . ' - ' . $l['nama_layanan']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="keterangan_desain">Keterangan Desain:</label>
            <input type="text" id="keterangan_desain" name="keterangan_desain" maxlength="200"
                   placeholder="Contoh: Logo kemeja kerja, benang merah"
                   value="<?= aman($input['keterangan_desain']) ?>" required>

            <label for="jumlah">Jumlah:</label>
            <input type="number" id="jumlah" name="jumlah" min="1" max="2147483647"
                   value="<?= aman($input['jumlah']) ?>" required>

            <label for="tarif">Tarif Layanan (Rp):</label>
            <input type="text" id="tarif" readonly>

            <label for="subtotal">Subtotal (Rp):</label>
            <input type="text" id="subtotal" readonly>

            <button type="submit" <?= (!$pesanan || !$layanan) ? 'disabled' : '' ?>>
                <?= $edit ? '💾 Update' : '✅ Tambah' ?>
            </button>
            <?php if ($edit): ?>
                <a href="detail_pesanan.php<?= $filter_pesanan !== '' ? '?id_pesanan=' . urlencode($filter_pesanan) : '' ?>" class="btn-cancel">Batal</a>
            <?php endif; ?>
        </form>

        <h3>📋 Daftar Detail Pesanan <?= $filter_pesanan !== '' ? '(Filter: ' . aman($filter_pesanan) . ')' : '' ?></h3>
        <?php if ($filter_pesanan !== ''): ?>
            <p style="margin-bottom:8px;"><a href="detail_pesanan.php" class="btn-back" style="margin-top:0;">Tampilkan Semua</a></p>
        <?php endif; ?>
        <table>
            <thead>
                <tr>
                    <th>ID Detail</th>
                    <th>Pesanan / Pelanggan</th>
                    <th>Layanan</th>
                    <th>Keterangan Desain</th>
                    <th>Jumlah</th>
                    <th>Tarif</th>
                    <th>Subtotal</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $grand_total = 0; ?>
                <?php if (!$result->num_rows): ?>
                    <tr>
                        <td colspan="8" style="text-align:center">Belum ada detail pesanan.</td>
                    </tr>
                <?php endif; ?>
                <?php while ($r = $result->fetch_assoc()): ?>
                    <?php $grand_total += (float)$r['subtotal']; ?>
                    <tr>
                        <td><?= aman($r['id_detail']) ?></td>
                        <td><?= aman($r['id_pesanan'] . ' - ' . ($r['nama_pelanggan'] ?? '-')) ?></td>
                        <td><?= aman($r['id_layanan'] . ' - ' . ($r['nama_layanan'] ?? '-')) ?></td>
                        <td><?= aman($r['keterangan_desain']) ?></td>
                        <td><?= aman($r['jumlah']) ?></td>
                        <td><?= aman(rupiah($r['tarif'])) ?></td>
                        <td><?= aman(rupiah($r['subtotal'])) ?></td>
                        <td>
                            <a class="btn-edit" href="detail_pesanan.php?edit=<?= urlencode($r['id_detail']) ?><?= $filter_pesanan !== '' ? '&id_pesanan=' . urlencode($filter_pesanan) : '' ?>">Edit</a>
                            <form method="POST" action="detail_pesanan.php<?= $filter_pesanan !== '' ? '?id_pesanan=' . urlencode($filter_pesanan) : '' ?>" style="display:inline"
                                  onsubmit="return confirm('Yakin menghapus detail pesanan?');">
                                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id_detail" value="<?= aman($r['id_detail']) ?>">
                                <button class="btn-delete" type="submit">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
            <?php if ($result->num_rows): ?>
                <tfoot>
                    <tr>
                        <th colspan="6" style="text-align:right;">Total:</th>
                        <th colspan="2"><?= aman(rupiah($grand_total)) ?></th>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>

        <a class="btn-back" href="index.php">⬅️ Kembali ke Dashboard</a>
    </div>

    <script>
        const layanan = document.getElementById('id_layanan');
        const jumlah = document.getElementById('jumlah');

        function hitung() {
            const pilihan = layanan.selectedOptions[0];
            const harga = pilihan?.dataset.tarif;

            document.getElementById('tarif').value =
                (harga == null || harga === '') ? '' : Number(harga).toLocaleString('id-ID');

            document.getElementById('subtotal').value =
                (harga == null || harga === '')
                    ? ''
                    : (Number(harga) * Number(jumlah.value)).toLocaleString('id-ID');
        }

        layanan.addEventListener('change', hitung);
        jumlah.addEventListener('input', hitung);
        hitung();
    </script>

    <footer>
        <p>&copy; 2026 Bordir Kreatif. All rights reserved.</p>
        <p>
            <a href="https://www.instagram.com/syashaa13?igsh=MWJrNjFucHBuMmFmMg==" target="_blank"><i class="fa-brands fa-instagram"></i>Instagram</a>
            <a href="https://www.tiktok.com/@syavct?_r=1&_t=ZS-973bNWDqraL" target="_blank"><i class="fa-brands fa-tiktok"></i>TikTok</a>
            <a href="https://t.me/Saskia1307" target="_blank"><i class="fa-brands fa-telegram"></i>Telegram</a>
        </p>
        <p>Contact: <a href="mailto:saskiaktb06@gmail.com">saskiaktb06@gmail.com</a></p>
    </footer>
</body>
</html>