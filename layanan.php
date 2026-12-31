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

$koneksi->set_charset("utf8mb4");

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$edit_layanan = null;

$kategori_list = [];
$res_kat = $koneksi->query("SELECT id_kategori, nama_kategori FROM tbl_kategori_012 ORDER BY id_kategori ASC");
if ($res_kat) {
    while ($k = $res_kat->fetch_assoc()) {
        $kategori_list[] = $k;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die("Permintaan tidak valid.");
    }

    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'create') {
            $id_layanan   = strtoupper(trim($_POST['id_layanan'] ?? ''));
            $id_kategori  = strtoupper(trim($_POST['id_kategori'] ?? ''));
            $nama_layanan = trim($_POST['nama_layanan'] ?? '');
            $tarif        = trim($_POST['tarif'] ?? '');

            if (
                $id_layanan === '' ||
                $id_kategori === '' ||
                $nama_layanan === '' ||
                $tarif === ''
            ) {
                $message = "Semua field wajib diisi!";
            } elseif (
                strlen($id_layanan) > 4 ||
                strlen($id_kategori) > 4 ||
                mb_strlen($nama_layanan) > 100 ||
                !is_numeric($tarif) ||
                !preg_match('/^\d+(\.\d{1,2})?$/', $tarif) ||
                (float)$tarif < 0 ||
                (float)$tarif > 999999.99
            ) {
                $message = "Data tidak valid atau melebihi batas kolom!";
            } else {
                $cek = $koneksi->prepare(
                    "SELECT id_layanan FROM tbl_layanan_012 WHERE id_layanan = ?"
                );
                $cek->bind_param("s", $id_layanan);
                $cek->execute();
                $cek->store_result();

                if ($cek->num_rows > 0) {
                    $message = "ID Layanan sudah terdaftar!";
                } else {
                    $tarif_float = (float)$tarif;

                    $stmt = $koneksi->prepare(
                        "INSERT INTO tbl_layanan_012 (id_layanan, id_kategori, nama_layanan, tarif) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->bind_param("sssd", $id_layanan, $id_kategori, $nama_layanan, $tarif_float);
                    $stmt->execute();
                    $stmt->close();

                    $cek->close();
                    header("Location: layanan.php?success=1");
                    exit();
                }
                $cek->close();
            }
        }

        if ($aksi === 'update') {
            $id_layanan   = strtoupper(trim($_POST['id_layanan'] ?? ''));
            $id_kategori  = strtoupper(trim($_POST['id_kategori'] ?? ''));
            $nama_layanan = trim($_POST['nama_layanan'] ?? '');
            $tarif        = trim($_POST['tarif'] ?? '');

            if (
                $id_layanan === '' ||
                $id_kategori === '' ||
                $nama_layanan === '' ||
                $tarif === ''
            ) {
                $message = "Semua field wajib diisi!";
            } elseif (
                strlen($id_layanan) > 4 ||
                strlen($id_kategori) > 4 ||
                mb_strlen($nama_layanan) > 100 ||
                !is_numeric($tarif) ||
                !preg_match('/^\d+(\.\d{1,2})?$/', $tarif) ||
                (float)$tarif < 0 ||
                (float)$tarif > 999999.99
            ) {
                $message = "Data tidak valid atau melebihi batas kolom!";
            } else {
                $tarif_float = (float)$tarif;

                $stmt = $koneksi->prepare(
                    "UPDATE tbl_layanan_012 SET id_kategori = ?, nama_layanan = ?, tarif = ? WHERE id_layanan = ?"
                );
                $stmt->bind_param("ssds", $id_kategori, $nama_layanan, $tarif_float, $id_layanan);
                $stmt->execute();
                $stmt->close();

                header("Location: layanan.php?success=2");
                exit();
            }
        }

        if ($aksi === 'delete') {
            $id_layanan = trim($_POST['id_layanan'] ?? '');

            $stmt = $koneksi->prepare(
                "DELETE FROM tbl_layanan_012 WHERE id_layanan = ?"
            );
            $stmt->bind_param("s", $id_layanan);
            $stmt->execute();
            $stmt->close();

            header("Location: layanan.php?success=3");
            exit();
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) {
            $message = "ID Layanan sudah terdaftar!";
        } elseif ($e->getCode() == 1451) {
            $message = "Data layanan tidak dapat dihapus karena masih digunakan pada detail pesanan.";
        } elseif ($e->getCode() == 1452) {
            $message = "Kategori yang dipilih tidak valid.";
        } else {
            error_log($e->getMessage());
            $message = "Operasi database gagal. Periksa koneksi dan struktur tabel.";
        }
    }
}

if (isset($_GET['edit'])) {
    $id_layanan = trim($_GET['edit']);

    $stmt = $koneksi->prepare(
        "SELECT id_layanan, id_kategori, nama_layanan, tarif FROM tbl_layanan_012 WHERE id_layanan = ?"
    );
    $stmt->bind_param("s", $id_layanan);
    $stmt->execute();

    $result_edit = $stmt->get_result();
    $edit_layanan = $result_edit->fetch_assoc();
    $stmt->close();

    if (!$edit_layanan) {
        $message = "Data layanan tidak ditemukan!";
    }
}

$result = $koneksi->query(
    "SELECT l.id_layanan, l.id_kategori, k.nama_kategori, l.nama_layanan, l.tarif
     FROM tbl_layanan_012 l
     LEFT JOIN tbl_kategori_012 k ON l.id_kategori = k.id_kategori
     ORDER BY l.id_layanan ASC"
);

$pesan_sukses = [
    '1' => 'Data layanan berhasil ditambahkan!',
    '2' => 'Data layanan berhasil diperbarui!',
    '3' => 'Data layanan berhasil dihapus!'
];

$success = $_GET['success'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Layanan - Bordir Kreatif</title>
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
                <li><a href="layanan.php" class="nav-link active">Data Layanan</a></li>
                <li><a href="pelanggan.php">Data Pelanggan</a></li>
                <li><a href="pesanan.php">Data Pesanan</a></li>
                <li><a href="detail_pesanan.php">Detail Pesanan</a></li>
                <li><a href="pembayaran.php">Data Pembayaran</a></li>
            </ul>
        </nav>
    </header>

    <div class="sidebar">
        <h2>🧵 BORDIR</h2>
        <a href="index.php">🏠 Dashboard</a>
        <a href="kategori.php">🏷️ Data Kategori</a>
        <a href="layanan.php" class="active">🪡 Data Layanan</a>
        <a href="pelanggan.php">👤 Data Pelanggan</a>
        <a href="pesanan.php">🧾 Data Pesanan</a>
        <a href="detail_pesanan.php">📄 Detail Pesanan</a>
        <a href="pembayaran.php">💳 Data Pembayaran</a>
    </div>

    <div class="container">
        <h2>🪡 Data Layanan</h2>

        <?php if ($message !== ''): ?>
            <div class="alert error">
                <?= aman($message); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($pesan_sukses[$success])): ?>
            <div class="alert success">
                <?= aman($pesan_sukses[$success]); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="layanan.php">
            <h3>
                <?= $edit_layanan ? "✏️ Edit Data Layanan" : "➕ Tambah Data Layanan"; ?>
            </h3>

            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="aksi" value="<?= $edit_layanan ? 'update' : 'create'; ?>">

            <label>ID Layanan:</label>
            <input type="text"
                   name="id_layanan"
                   maxlength="4"
                   placeholder="Contoh: LY01"
                   value="<?= aman($edit_layanan['id_layanan'] ?? ''); ?>"
                   <?= $edit_layanan ? 'readonly' : ''; ?>
                   required>

            <label>Kategori:</label>
            <select name="id_kategori" required>
                <option value="">-- Pilih Kategori --</option>
                <?php foreach ($kategori_list as $kat): ?>
                    <?php $selected = (($edit_layanan['id_kategori'] ?? '') === $kat['id_kategori']) ? 'selected' : ''; ?>
                    <option value="<?= aman($kat['id_kategori']); ?>" <?= $selected; ?>>
                        <?= aman($kat['id_kategori'] . ' - ' . $kat['nama_kategori']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Nama Layanan:</label>
            <input type="text"
                   name="nama_layanan"
                   maxlength="100"
                   placeholder="Contoh: Logo dada"
                   value="<?= aman($edit_layanan['nama_layanan'] ?? ''); ?>"
                   required>

            <label>Tarif Layanan:</label>
            <input type="number"
                   name="tarif"
                   min="0"
                   max="999999.99"
                   step="0.01"
                   placeholder="Contoh: 15000"
                   value="<?= aman($edit_layanan['tarif'] ?? ''); ?>"
                   required>

            <button type="submit">
                <?= $edit_layanan ? "💾 Update" : "✅ Tambah"; ?>
            </button>

            <?php if ($edit_layanan): ?>
                <a href="layanan.php" class="btn-cancel">Batal</a>
            <?php endif; ?>
        </form>

        <h3>📋 Daftar Layanan</h3>

        <table>
            <thead>
                <tr>
                    <th>ID Layanan</th>
                    <th>Kategori</th>
                    <th>Nama Layanan</th>
                    <th>Tarif</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?= aman($row['id_layanan']); ?></td>
                            <td><?= aman(($row['nama_kategori'] ?? '-') . ' (' . $row['id_kategori'] . ')'); ?></td>
                            <td><?= aman($row['nama_layanan']); ?></td>
                            <td>Rp <?= number_format((float)$row['tarif'], 2, ',', '.'); ?></td>
                            <td>
                                <a href="layanan.php?edit=<?= urlencode($row['id_layanan']); ?>" class="btn-edit">Edit</a>

                                <form method="POST"
                                      action="layanan.php"
                                      style="display:inline;"
                                      onsubmit="return confirm('Yakin ingin menghapus data layanan ini?');">

                                    <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="aksi" value="delete">
                                    <input type="hidden" name="id_layanan" value="<?= aman($row['id_layanan']); ?>">

                                    <button type="submit" class="btn-delete">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align:center;">Belum ada data layanan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <a href="index.php" class="btn-back">⬅️ Kembali ke Dashboard</a>
    </div>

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