-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 30, 2026 at 04:07 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_bordirkreatif_2559201012`
--

-- --------------------------------------------------------

--
-- Table structure for table `tbl_detail_pesanan_012`
--

CREATE TABLE `tbl_detail_pesanan_012` (
  `id_detail` varchar(5) NOT NULL,
  `id_pesanan` varchar(4) NOT NULL,
  `id_layanan` varchar(4) NOT NULL,
  `keterangan_desain` varchar(200) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `tarif` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_detail_pesanan_012`
--

INSERT INTO `tbl_detail_pesanan_012` (`id_detail`, `id_pesanan`, `id_layanan`, `keterangan_desain`, `jumlah`, `tarif`) VALUES
('DT001', 'PS01', 'LY01', 'Logo kemeja kerja, benang merah', 12, 15000.00),
('DT002', 'PS01', 'LY02', 'Nama dada huruf kapital', 12, 7500.00),
('DT003', 'PS02', 'LY03', 'Badge angkatan 5cm', 30, 20000.00),
('DT004', 'PS03', 'LY01', 'Logo hoodie satuan', 4, 15000.00);

-- --------------------------------------------------------

--
-- Table structure for table `tbl_kategori_012`
--

CREATE TABLE `tbl_kategori_012` (
  `id_kategori` varchar(4) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_kategori_012`
--

INSERT INTO `tbl_kategori_012` (`id_kategori`, `nama_kategori`) VALUES
('KT01', 'Bordir Logo'),
('KT02', 'Bordir Nama'),
('KT03', 'Patch & Badge'),
('KT04', 'Bordir Seragam'),
('KT05', 'Bordir Jaket & Hoodie');

-- --------------------------------------------------------

--
-- Table structure for table `tbl_layanan_012`
--

CREATE TABLE `tbl_layanan_012` (
  `id_layanan` varchar(4) NOT NULL,
  `id_kategori` varchar(4) NOT NULL,
  `nama_layanan` varchar(100) NOT NULL,
  `tarif` decimal(8,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_layanan_012`
--

INSERT INTO `tbl_layanan_012` (`id_layanan`, `id_kategori`, `nama_layanan`, `tarif`) VALUES
('LY01', 'KT01', 'Logo dada', 15000.00),
('LY02', 'KT02', 'Nama seragam', 7500.00),
('LY03', 'KT03', 'Badge lengan', 20000.00),
('LY04', 'KT04', 'Bordir kemeja kerja set', 35000.00),
('LY05', 'KT05', 'Bordir hoodie depan belakang', 45000.00);

-- --------------------------------------------------------

--
-- Table structure for table `tbl_pelanggan_012`
--

CREATE TABLE `tbl_pelanggan_012` (
  `id_pelanggan` varchar(4) NOT NULL,
  `nama_pelanggan` varchar(100) NOT NULL,
  `alamat` text NOT NULL,
  `no_hp` varchar(13) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_pelanggan_012`
--

INSERT INTO `tbl_pelanggan_012` (`id_pelanggan`, `nama_pelanggan`, `alamat`, `no_hp`) VALUES
('PL01', 'Rangga', 'Jl. Melati No. 12, Kotabumi', '081234567890'),
('PL02', 'CV Karya Yuna', 'Jl. Soekarno Hatta No. 45', '085266778899'),
('PL03', 'Sasa El', 'Jl. Kenanga No. 8', '082199887766');

-- --------------------------------------------------------

--
-- Table structure for table `tbl_pembayaran_012`
--

CREATE TABLE `tbl_pembayaran_012` (
  `id_pembayaran` varchar(5) NOT NULL,
  `id_pesanan` varchar(4) NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `metode_bayar` enum('tunai','transfer','QRIS') NOT NULL,
  `jumlah_bayar` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_pembayaran_012`
--

INSERT INTO `tbl_pembayaran_012` (`id_pembayaran`, `id_pesanan`, `tanggal_bayar`, `metode_bayar`, `jumlah_bayar`) VALUES
('BY001', 'PS01', '2026-12-08', 'transfer', 270000.00),
('BY002', 'PS02', '2026-12-11', 'QRIS', 600000.00),
('BY003', 'PS03', '2026-12-19', 'tunai', 60000.00);

-- --------------------------------------------------------

--
-- Table structure for table `tbl_pesanan_012`
--

CREATE TABLE `tbl_pesanan_012` (
  `id_pesanan` varchar(4) NOT NULL,
  `id_pelanggan` varchar(4) NOT NULL,
  `tanggal_pesanan` date NOT NULL,
  `tanggal_selesai` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tbl_pesanan_012`
--

INSERT INTO `tbl_pesanan_012` (`id_pesanan`, `id_pelanggan`, `tanggal_pesanan`, `tanggal_selesai`) VALUES
('PS01', 'PL01', '2026-12-08', '2026-12-13'),
('PS02', 'PL02', '2026-12-11', '2026-12-18'),
('PS03', 'PL03', '2026-12-19', '2026-12-24');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `tbl_detail_pesanan_012`
--
ALTER TABLE `tbl_detail_pesanan_012`
  ADD PRIMARY KEY (`id_detail`),
  ADD KEY `id_pesanan` (`id_pesanan`),
  ADD KEY `id_layanan` (`id_layanan`);

--
-- Indexes for table `tbl_kategori_012`
--
ALTER TABLE `tbl_kategori_012`
  ADD PRIMARY KEY (`id_kategori`);

--
-- Indexes for table `tbl_layanan_012`
--
ALTER TABLE `tbl_layanan_012`
  ADD PRIMARY KEY (`id_layanan`),
  ADD KEY `id_kategori` (`id_kategori`);

--
-- Indexes for table `tbl_pelanggan_012`
--
ALTER TABLE `tbl_pelanggan_012`
  ADD PRIMARY KEY (`id_pelanggan`);

--
-- Indexes for table `tbl_pembayaran_012`
--
ALTER TABLE `tbl_pembayaran_012`
  ADD PRIMARY KEY (`id_pembayaran`),
  ADD KEY `id_pesanan` (`id_pesanan`);

--
-- Indexes for table `tbl_pesanan_012`
--
ALTER TABLE `tbl_pesanan_012`
  ADD PRIMARY KEY (`id_pesanan`),
  ADD KEY `id_pelanggan` (`id_pelanggan`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tbl_detail_pesanan_012`
--
ALTER TABLE `tbl_detail_pesanan_012`
  ADD CONSTRAINT `tbl_detail_pesanan_012_ibfk_1` FOREIGN KEY (`id_pesanan`) REFERENCES `tbl_pesanan_012` (`id_pesanan`),
  ADD CONSTRAINT `tbl_detail_pesanan_012_ibfk_2` FOREIGN KEY (`id_layanan`) REFERENCES `tbl_layanan_012` (`id_layanan`);

--
-- Constraints for table `tbl_layanan_012`
--
ALTER TABLE `tbl_layanan_012`
  ADD CONSTRAINT `tbl_layanan_012_ibfk_1` FOREIGN KEY (`id_kategori`) REFERENCES `tbl_kategori_012` (`id_kategori`);

--
-- Constraints for table `tbl_pembayaran_012`
--
ALTER TABLE `tbl_pembayaran_012`
  ADD CONSTRAINT `tbl_pembayaran_012_ibfk_1` FOREIGN KEY (`id_pesanan`) REFERENCES `tbl_pesanan_012` (`id_pesanan`);

--
-- Constraints for table `tbl_pesanan_012`
--
ALTER TABLE `tbl_pesanan_012`
  ADD CONSTRAINT `tbl_pesanan_012_ibfk_1` FOREIGN KEY (`id_pelanggan`) REFERENCES `tbl_pelanggan_012` (`id_pelanggan`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
