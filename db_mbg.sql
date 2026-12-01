-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 30 Nov 2026 pada 09.37
-- Versi skema: v2 (2026-12-XX)
--   - Tambah kolom `status` di `pengiriman_harian`
--   - Tambah tabel `stok_transaksi` (ledger) + trigger sinkronisasi stok
--   - Ganti `v_siswa_sd/smp/sma` dengan `v_siswa_detail`
--   - Sumber tunggal skema; tidak ada folder `migrations/`
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_mbg`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `alergi_siswa`
--

CREATE TABLE `alergi_siswa` (
  `id_sekolah` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `id_bahan` int(11) NOT NULL,
  `keterangan` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `alergi_siswa`
--

INSERT INTO `alergi_siswa` (`id_sekolah`, `id_siswa`, `id_bahan`, `keterangan`) VALUES
(1, 40, 2, 'Gatal-gatal'),
(1, 80, 3, 'Ruam kulit'),
(1, 120, 5, 'Sakit perut'),
(2, 40, 3, 'Ruam kulit'),
(2, 80, 5, 'Sakit perut'),
(2, 120, 2, 'Gatal-gatal'),
(2, 160, 3, 'Ruam kulit'),
(2, 200, 5, 'Sakit perut'),
(2, 240, 2, 'Gatal-gatal'),
(2, 280, 3, 'Ruam kulit'),
(2, 320, 5, 'Sakit perut'),
(2, 360, 2, 'Gatal-gatal'),
(2, 400, 3, 'Ruam kulit'),
(2, 440, 5, 'Sakit perut'),
(2, 480, 2, 'Gatal-gatal'),
(3, 40, 5, 'Sakit perut'),
(3, 80, 2, 'Gatal-gatal'),
(3, 120, 3, 'Ruam kulit'),
(3, 160, 5, 'Sakit perut'),
(3, 200, 2, 'Gatal-gatal'),
(3, 240, 3, 'Ruam kulit'),
(3, 280, 5, 'Sakit perut'),
(3, 320, 2, 'Gatal-gatal'),
(3, 360, 3, 'Ruam kulit'),
(3, 400, 5, 'Sakit perut'),
(3, 440, 2, 'Gatal-gatal'),
(3, 480, 3, 'Ruam kulit'),
(3, 520, 5, 'Sakit perut'),
(3, 560, 2, 'Gatal-gatal'),
(3, 600, 3, 'Ruam kulit'),
(3, 640, 5, 'Sakit perut'),
(3, 680, 2, 'Gatal-gatal'),
(3, 720, 3, 'Ruam kulit');

-- --------------------------------------------------------

--
-- Struktur dari tabel `bahan_baku`
--

CREATE TABLE `bahan_baku` (
  `id_bahan` int(11) NOT NULL,
  `nama_bahan` varchar(100) NOT NULL,
  `satuan` varchar(10) NOT NULL,
  `stok` decimal(10,2) DEFAULT 0.00 CHECK (`stok` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `bahan_baku`
--

INSERT INTO `bahan_baku` (`id_bahan`, `nama_bahan`, `satuan`, `stok`) VALUES
(1, 'Beras', 'kg', 500.00),
(2, 'Ayam', 'kg', 200.00),
(3, 'Telur', 'kg', 150.00),
(4, 'Bayam', 'kg', 100.00),
(5, 'Susu', 'liter', 300.00),
(6, 'Minyak Goreng', 'liter', 80.00),
(7, 'Tempe', 'kg', 120.00),
(8, 'Tahu', 'kg', 100.00),
(9, 'Wortel', 'kg', 90.00),
(10, 'Pisang', 'kg', 150.00),
(11, 'Jeruk', 'kg', 130.00);

-- --------------------------------------------------------

--
-- Struktur dari tabel `stok_transaksi` (BARU di v2: ledger stok)
--

CREATE TABLE `stok_transaksi` (
  `id_transaksi` int(11) NOT NULL AUTO_INCREMENT,
  `id_bahan` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `tipe` ENUM('masuk','keluar','koreksi') NOT NULL,
  `jumlah` decimal(10,2) NOT NULL CHECK (`jumlah` > 0),
  `referensi` varchar(100) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_transaksi`),
  KEY `id_bahan` (`id_bahan`),
  KEY `idx_tanggal_tipe` (`tanggal`,`tipe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Saldo awal stok sebagai transaksi `masuk` bertipe `opening_balance`.
-- PENTING: di-insert SEBELUM trigger dibuat (lihat langkah 6)
-- agar `bahan_baku.stok` tidak dobel.
--

INSERT INTO `stok_transaksi` (`id_bahan`, `tanggal`, `tipe`, `jumlah`, `referensi`, `keterangan`)
SELECT `id_bahan`, '2026-11-30', 'masuk', `stok`, 'opening_balance', 'Saldo awal migrasi ledger'
FROM `bahan_baku`
WHERE `stok` > 0;

-- --------------------------------------------------------

--
-- Struktur dari tabel `dapur_umum`
--

CREATE TABLE `dapur_umum` (
  `id_dapur` int(11) NOT NULL,
  `nama_dapur` varchar(100) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `kapasitas_porsi` int(11) NOT NULL CHECK (`kapasitas_porsi` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `dapur_umum`
--

INSERT INTO `dapur_umum` (`id_dapur`, `nama_dapur`, `alamat`, `kapasitas_porsi`) VALUES
(1, 'SPPG Surabaya Timur', 'Jl. Rungkut No. 10, Surabaya', 3000),
(2, 'SPPG Surabaya Barat', 'Jl. Mayjen Sungkono No. 5, Surabaya', 2000);

-- --------------------------------------------------------

--
-- Struktur dari tabel `detail_menu_bahan`
--

CREATE TABLE `detail_menu_bahan` (
  `id_menu` int(11) NOT NULL,
  `id_bahan` int(11) NOT NULL,
  `jumlah_per_porsi` decimal(8,3) NOT NULL CHECK (`jumlah_per_porsi` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `detail_menu_bahan`
--

INSERT INTO `detail_menu_bahan` (`id_menu`, `id_bahan`, `jumlah_per_porsi`) VALUES
(1, 1, 0.100),
(1, 2, 0.080),
(1, 4, 0.050),
(1, 6, 0.010),
(1, 10, 0.080),
(2, 1, 0.100),
(2, 3, 0.060),
(2, 4, 0.050),
(2, 5, 0.200),
(2, 11, 0.100),
(3, 1, 0.100),
(3, 2, 0.080),
(3, 5, 0.200),
(3, 6, 0.010),
(3, 7, 0.050),
(3, 9, 0.040),
(4, 1, 0.100),
(4, 2, 0.070),
(4, 3, 0.050),
(4, 4, 0.050),
(4, 6, 0.010),
(4, 8, 0.050),
(5, 1, 0.100),
(5, 3, 0.060),
(5, 4, 0.060),
(5, 6, 0.010),
(5, 7, 0.050),
(5, 11, 0.100);

-- --------------------------------------------------------

--
-- Struktur dari tabel `paket_menu`
--

CREATE TABLE `paket_menu` (
  `id_menu` int(11) NOT NULL,
  `nama_menu` varchar(100) NOT NULL,
  `kalori` int(11) DEFAULT NULL CHECK (`kalori` > 0),
  `deskripsi` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `paket_menu`
--

INSERT INTO `paket_menu` (`id_menu`, `nama_menu`, `kalori`, `deskripsi`) VALUES
(1, 'Menu A', 600, 'Nasi, ayam goreng, sayur bayam, pisang'),
(2, 'Menu B', 550, 'Nasi, telur dadar, sayur bayam, susu, jeruk'),
(3, 'Menu C', 580, 'Nasi, ayam goreng, tempe, tumis wortel, susu'),
(4, 'Menu D', 650, 'Nasi, ayam goreng, telur rebus, tahu, sayur bayam'),
(5, 'Menu E', 520, 'Nasi, telur dadar, tempe, sayur bayam, jeruk');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengiriman_harian`
--

CREATE TABLE `pengiriman_harian` (
  `id_pengiriman` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `id_dapur` int(11) NOT NULL,
  `id_sekolah` int(11) NOT NULL,
  `id_menu` int(11) NOT NULL,
  `porsi_dikirim` int(11) NOT NULL CHECK (`porsi_dikirim` >= 0),
  `porsi_diterima` int(11) DEFAULT NULL CHECK (`porsi_diterima` >= 0),
  `status` ENUM('direncanakan','dikirim','diterima','diterima_sebagian','dibatalkan') NOT NULL DEFAULT 'direncanakan'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengiriman_harian`
--

INSERT INTO `pengiriman_harian` (`id_pengiriman`, `tanggal`, `id_dapur`, `id_sekolah`, `id_menu`, `porsi_dikirim`, `porsi_diterima`, `status`) VALUES
(1, '2026-11-30', 1, 1, 1, 120, 118, 'diterima_sebagian'),
(2, '2026-11-30', 2, 2, 2, 480, NULL, 'dikirim'),
(3, '2026-11-29', 1, 1, 2, 120, 120, 'diterima'),
(4, '2026-11-29', 2, 2, 1, 480, 475, 'diterima_sebagian'),
(5, '2026-11-29', 2, 3, 1, 720, 720, 'diterima'),
(6, '2026-11-28', 1, 1, 1, 120, 120, 'diterima'),
(7, '2026-11-28', 2, 2, 2, 480, 480, 'diterima'),
(8, '2026-11-28', 2, 3, 2, 720, 715, 'diterima_sebagian'),
(9, '2026-11-27', 1, 1, 3, 120, 120, 'diterima'),
(10, '2026-11-27', 2, 2, 4, 480, 478, 'diterima_sebagian'),
(11, '2026-11-27', 2, 3, 5, 720, 720, 'diterima'),
(12, '2026-11-26', 1, 1, 4, 120, 119, 'diterima_sebagian'),
(13, '2026-11-26', 2, 2, 5, 480, 480, 'diterima'),
(14, '2026-11-26', 2, 3, 3, 720, 718, 'diterima_sebagian');

-- --------------------------------------------------------

--
-- Struktur dari tabel `sekolah`
--

CREATE TABLE `sekolah` (
  `id_sekolah` int(11) NOT NULL,
  `nama_sekolah` varchar(100) NOT NULL,
  `alamat` varchar(255) NOT NULL,
  `jenjang` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `sekolah`
--

INSERT INTO `sekolah` (`id_sekolah`, `nama_sekolah`, `alamat`, `jenjang`) VALUES
(1, 'SDN Merdeka', 'Jl. Merdeka No. 1', 'SD'),
(2, 'SMPN 1 Maju', 'Jl. Maju No. 3', 'SMP'),
(3, 'SMAN 1 Bangsa', 'Jl. Bangsa No. 8', 'SMA');

-- --------------------------------------------------------

--
-- Struktur dari tabel `siswa`
--

CREATE TABLE `siswa` (
  `id_sekolah` int(11) NOT NULL,
  `id_siswa` int(11) NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `kelas` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `siswa`
--

INSERT INTO `siswa` (`id_sekolah`, `id_siswa`, `nama_siswa`, `kelas`) VALUES
(1, 1, 'Andi Pratama', '1'),
(1, 2, 'Budi Pratama', '1'),
(1, 3, 'Citra Pratama', '1'),
(1, 4, 'Dewi Pratama', '1'),
(1, 5, 'Eko Pratama', '1'),
(1, 6, 'Fitri Pratama', '1'),
(1, 7, 'Gilang Pratama', '1'),
(1, 8, 'Hana Pratama', '1'),
(1, 9, 'Indra Pratama', '1'),
(1, 10, 'Joko Pratama', '1'),
(1, 11, 'Kiki Pratama', '1'),
(1, 12, 'Lestari Pratama', '1'),
(1, 13, 'Maya Pratama', '1'),
(1, 14, 'Naufal Pratama', '1'),
(1, 15, 'Olivia Pratama', '1'),
(1, 16, 'Putra Pratama', '1'),
(1, 17, 'Qori Pratama', '1'),
(1, 18, 'Rizky Pratama', '1'),
(1, 19, 'Siti Pratama', '1'),
(1, 20, 'Tegar Pratama', '1'),
(1, 21, 'Umar Pratama', '2'),
(1, 22, 'Vina Pratama', '2'),
(1, 23, 'Wahyu Pratama', '2'),
(1, 24, 'Yusuf Pratama', '2'),
(1, 25, 'Zahra Pratama', '2'),
(1, 26, 'Agus Pratama', '2'),
(1, 27, 'Bayu Pratama', '2'),
(1, 28, 'Cahya Pratama', '2'),
(1, 29, 'Dimas Pratama', '2'),
(1, 30, 'Erika Pratama', '2'),
(1, 31, 'Farhan Pratama', '2'),
(1, 32, 'Gita Pratama', '2'),
(1, 33, 'Hendra Pratama', '2'),
(1, 34, 'Intan Pratama', '2'),
(1, 35, 'Jihan Pratama', '2'),
(1, 36, 'Kevin Pratama', '2'),
(1, 37, 'Laila Pratama', '2'),
(1, 38, 'Miko Pratama', '2'),
(1, 39, 'Nadia Pratama', '2'),
(1, 40, 'Oki Pratama', '2'),
(1, 41, 'Andi Santoso', '3'),
(1, 42, 'Budi Santoso', '3'),
(1, 43, 'Citra Santoso', '3'),
(1, 44, 'Dewi Santoso', '3'),
(1, 45, 'Eko Santoso', '3'),
(1, 46, 'Fitri Santoso', '3'),
(1, 47, 'Gilang Santoso', '3'),
(1, 48, 'Hana Santoso', '3'),
(1, 49, 'Indra Santoso', '3'),
(1, 50, 'Joko Santoso', '3'),
(1, 51, 'Kiki Santoso', '3'),
(1, 52, 'Lestari Santoso', '3'),
(1, 53, 'Maya Santoso', '3'),
(1, 54, 'Naufal Santoso', '3'),
(1, 55, 'Olivia Santoso', '3'),
(1, 56, 'Putra Santoso', '3'),
(1, 57, 'Qori Santoso', '3'),
(1, 58, 'Rizky Santoso', '3'),
(1, 59, 'Siti Santoso', '3'),
(1, 60, 'Tegar Santoso', '3'),
(1, 61, 'Umar Santoso', '4'),
(1, 62, 'Vina Santoso', '4'),
(1, 63, 'Wahyu Santoso', '4'),
(1, 64, 'Yusuf Santoso', '4'),
(1, 65, 'Zahra Santoso', '4'),
(1, 66, 'Agus Santoso', '4'),
(1, 67, 'Bayu Santoso', '4'),
(1, 68, 'Cahya Santoso', '4'),
(1, 69, 'Dimas Santoso', '4'),
(1, 70, 'Erika Santoso', '4'),
(1, 71, 'Farhan Santoso', '4'),
(1, 72, 'Gita Santoso', '4'),
(1, 73, 'Hendra Santoso', '4'),
(1, 74, 'Intan Santoso', '4'),
(1, 75, 'Jihan Santoso', '4'),
(1, 76, 'Kevin Santoso', '4'),
(1, 77, 'Laila Santoso', '4'),
(1, 78, 'Miko Santoso', '4'),
(1, 79, 'Nadia Santoso', '4'),
(1, 80, 'Oki Santoso', '4'),
(1, 81, 'Andi Wijaya', '5'),
(1, 82, 'Budi Wijaya', '5'),
(1, 83, 'Citra Wijaya', '5'),
(1, 84, 'Dewi Wijaya', '5'),
(1, 85, 'Eko Wijaya', '5'),
(1, 86, 'Fitri Wijaya', '5'),
(1, 87, 'Gilang Wijaya', '5'),
(1, 88, 'Hana Wijaya', '5'),
(1, 89, 'Indra Wijaya', '5'),
(1, 90, 'Joko Wijaya', '5'),
(1, 91, 'Kiki Wijaya', '5'),
(1, 92, 'Lestari Wijaya', '5'),
(1, 93, 'Maya Wijaya', '5'),
(1, 94, 'Naufal Wijaya', '5'),
(1, 95, 'Olivia Wijaya', '5'),
(1, 96, 'Putra Wijaya', '5'),
(1, 97, 'Qori Wijaya', '5'),
(1, 98, 'Rizky Wijaya', '5'),
(1, 99, 'Siti Wijaya', '5'),
(1, 100, 'Tegar Wijaya', '5'),
(1, 101, 'Umar Wijaya', '6'),
(1, 102, 'Vina Wijaya', '6'),
(1, 103, 'Wahyu Wijaya', '6'),
(1, 104, 'Yusuf Wijaya', '6'),
(1, 105, 'Zahra Wijaya', '6'),
(1, 106, 'Agus Wijaya', '6'),
(1, 107, 'Bayu Wijaya', '6'),
(1, 108, 'Cahya Wijaya', '6'),
(1, 109, 'Dimas Wijaya', '6'),
(1, 110, 'Erika Wijaya', '6'),
(1, 111, 'Farhan Wijaya', '6'),
(1, 112, 'Gita Wijaya', '6'),
(1, 113, 'Hendra Wijaya', '6'),
(1, 114, 'Intan Wijaya', '6'),
(1, 115, 'Jihan Wijaya', '6'),
(1, 116, 'Kevin Wijaya', '6'),
(1, 117, 'Laila Wijaya', '6'),
(1, 118, 'Miko Wijaya', '6'),
(1, 119, 'Nadia Wijaya', '6'),
(1, 120, 'Oki Wijaya', '6'),
(2, 1, 'Andi Kusuma', '7A'),
(2, 2, 'Budi Kusuma', '7A'),
(2, 3, 'Citra Kusuma', '7A'),
(2, 4, 'Dewi Kusuma', '7A'),
(2, 5, 'Eko Kusuma', '7A'),
(2, 6, 'Fitri Kusuma', '7A'),
(2, 7, 'Gilang Kusuma', '7A'),
(2, 8, 'Hana Kusuma', '7A'),
(2, 9, 'Indra Kusuma', '7A'),
(2, 10, 'Joko Kusuma', '7A'),
(2, 11, 'Kiki Kusuma', '7A'),
(2, 12, 'Lestari Kusuma', '7A'),
(2, 13, 'Maya Kusuma', '7A'),
(2, 14, 'Naufal Kusuma', '7A'),
(2, 15, 'Olivia Kusuma', '7A'),
(2, 16, 'Putra Kusuma', '7A'),
(2, 17, 'Qori Kusuma', '7A'),
(2, 18, 'Rizky Kusuma', '7A'),
(2, 19, 'Siti Kusuma', '7A'),
(2, 20, 'Tegar Kusuma', '7A'),
(2, 21, 'Umar Kusuma', '7B'),
(2, 22, 'Vina Kusuma', '7B'),
(2, 23, 'Wahyu Kusuma', '7B'),
(2, 24, 'Yusuf Kusuma', '7B'),
(2, 25, 'Zahra Kusuma', '7B'),
(2, 26, 'Agus Kusuma', '7B'),
(2, 27, 'Bayu Kusuma', '7B'),
(2, 28, 'Cahya Kusuma', '7B'),
(2, 29, 'Dimas Kusuma', '7B'),
(2, 30, 'Erika Kusuma', '7B'),
(2, 31, 'Farhan Kusuma', '7B'),
(2, 32, 'Gita Kusuma', '7B'),
(2, 33, 'Hendra Kusuma', '7B'),
(2, 34, 'Intan Kusuma', '7B'),
(2, 35, 'Jihan Kusuma', '7B'),
(2, 36, 'Kevin Kusuma', '7B'),
(2, 37, 'Laila Kusuma', '7B'),
(2, 38, 'Miko Kusuma', '7B'),
(2, 39, 'Nadia Kusuma', '7B'),
(2, 40, 'Oki Kusuma', '7B'),
(2, 41, 'Andi Hidayat', '7C'),
(2, 42, 'Budi Hidayat', '7C'),
(2, 43, 'Citra Hidayat', '7C'),
(2, 44, 'Dewi Hidayat', '7C'),
(2, 45, 'Eko Hidayat', '7C'),
(2, 46, 'Fitri Hidayat', '7C'),
(2, 47, 'Gilang Hidayat', '7C'),
(2, 48, 'Hana Hidayat', '7C'),
(2, 49, 'Indra Hidayat', '7C'),
(2, 50, 'Joko Hidayat', '7C'),
(2, 51, 'Kiki Hidayat', '7C'),
(2, 52, 'Lestari Hidayat', '7C'),
(2, 53, 'Maya Hidayat', '7C'),
(2, 54, 'Naufal Hidayat', '7C'),
(2, 55, 'Olivia Hidayat', '7C'),
(2, 56, 'Putra Hidayat', '7C'),
(2, 57, 'Qori Hidayat', '7C'),
(2, 58, 'Rizky Hidayat', '7C'),
(2, 59, 'Siti Hidayat', '7C'),
(2, 60, 'Tegar Hidayat', '7C'),
(2, 61, 'Umar Hidayat', '7D'),
(2, 62, 'Vina Hidayat', '7D'),
(2, 63, 'Wahyu Hidayat', '7D'),
(2, 64, 'Yusuf Hidayat', '7D'),
(2, 65, 'Zahra Hidayat', '7D'),
(2, 66, 'Agus Hidayat', '7D'),
(2, 67, 'Bayu Hidayat', '7D'),
(2, 68, 'Cahya Hidayat', '7D'),
(2, 69, 'Dimas Hidayat', '7D'),
(2, 70, 'Erika Hidayat', '7D'),
(2, 71, 'Farhan Hidayat', '7D'),
(2, 72, 'Gita Hidayat', '7D'),
(2, 73, 'Hendra Hidayat', '7D'),
(2, 74, 'Intan Hidayat', '7D'),
(2, 75, 'Jihan Hidayat', '7D'),
(2, 76, 'Kevin Hidayat', '7D'),
(2, 77, 'Laila Hidayat', '7D'),
(2, 78, 'Miko Hidayat', '7D'),
(2, 79, 'Nadia Hidayat', '7D'),
(2, 80, 'Oki Hidayat', '7D'),
(2, 81, 'Andi Saputra', '7E'),
(2, 82, 'Budi Saputra', '7E'),
(2, 83, 'Citra Saputra', '7E'),
(2, 84, 'Dewi Saputra', '7E'),
(2, 85, 'Eko Saputra', '7E'),
(2, 86, 'Fitri Saputra', '7E'),
(2, 87, 'Gilang Saputra', '7E'),
(2, 88, 'Hana Saputra', '7E'),
(2, 89, 'Indra Saputra', '7E'),
(2, 90, 'Joko Saputra', '7E'),
(2, 91, 'Kiki Saputra', '7E'),
(2, 92, 'Lestari Saputra', '7E'),
(2, 93, 'Maya Saputra', '7E'),
(2, 94, 'Naufal Saputra', '7E'),
(2, 95, 'Olivia Saputra', '7E'),
(2, 96, 'Putra Saputra', '7E'),
(2, 97, 'Qori Saputra', '7E'),
(2, 98, 'Rizky Saputra', '7E'),
(2, 99, 'Siti Saputra', '7E'),
(2, 100, 'Tegar Saputra', '7E'),
(2, 101, 'Umar Saputra', '7F'),
(2, 102, 'Vina Saputra', '7F'),
(2, 103, 'Wahyu Saputra', '7F'),
(2, 104, 'Yusuf Saputra', '7F'),
(2, 105, 'Zahra Saputra', '7F'),
(2, 106, 'Agus Saputra', '7F'),
(2, 107, 'Bayu Saputra', '7F'),
(2, 108, 'Cahya Saputra', '7F'),
(2, 109, 'Dimas Saputra', '7F'),
(2, 110, 'Erika Saputra', '7F'),
(2, 111, 'Farhan Saputra', '7F'),
(2, 112, 'Gita Saputra', '7F'),
(2, 113, 'Hendra Saputra', '7F'),
(2, 114, 'Intan Saputra', '7F'),
(2, 115, 'Jihan Saputra', '7F'),
(2, 116, 'Kevin Saputra', '7F'),
(2, 117, 'Laila Saputra', '7F'),
(2, 118, 'Miko Saputra', '7F'),
(2, 119, 'Nadia Saputra', '7F'),
(2, 120, 'Oki Saputra', '7F'),
(2, 121, 'Andi Permana', '7G'),
(2, 122, 'Budi Permana', '7G'),
(2, 123, 'Citra Permana', '7G'),
(2, 124, 'Dewi Permana', '7G'),
(2, 125, 'Eko Permana', '7G'),
(2, 126, 'Fitri Permana', '7G'),
(2, 127, 'Gilang Permana', '7G'),
(2, 128, 'Hana Permana', '7G'),
(2, 129, 'Indra Permana', '7G'),
(2, 130, 'Joko Permana', '7G'),
(2, 131, 'Kiki Permana', '7G'),
(2, 132, 'Lestari Permana', '7G'),
(2, 133, 'Maya Permana', '7G'),
(2, 134, 'Naufal Permana', '7G'),
(2, 135, 'Olivia Permana', '7G'),
(2, 136, 'Putra Permana', '7G'),
(2, 137, 'Qori Permana', '7G'),
(2, 138, 'Rizky Permana', '7G'),
(2, 139, 'Siti Permana', '7G'),
(2, 140, 'Tegar Permana', '7G'),
(2, 141, 'Umar Permana', '7H'),
(2, 142, 'Vina Permana', '7H'),
(2, 143, 'Wahyu Permana', '7H'),
(2, 144, 'Yusuf Permana', '7H'),
(2, 145, 'Zahra Permana', '7H'),
(2, 146, 'Agus Permana', '7H'),
(2, 147, 'Bayu Permana', '7H'),
(2, 148, 'Cahya Permana', '7H'),
(2, 149, 'Dimas Permana', '7H'),
(2, 150, 'Erika Permana', '7H'),
(2, 151, 'Farhan Permana', '7H'),
(2, 152, 'Gita Permana', '7H'),
(2, 153, 'Hendra Permana', '7H'),
(2, 154, 'Intan Permana', '7H'),
(2, 155, 'Jihan Permana', '7H'),
(2, 156, 'Kevin Permana', '7H'),
(2, 157, 'Laila Permana', '7H'),
(2, 158, 'Miko Permana', '7H'),
(2, 159, 'Nadia Permana', '7H'),
(2, 160, 'Oki Permana', '7H'),
(2, 161, 'Andi Susanto', '8A'),
(2, 162, 'Budi Susanto', '8A'),
(2, 163, 'Citra Susanto', '8A'),
(2, 164, 'Dewi Susanto', '8A'),
(2, 165, 'Eko Susanto', '8A'),
(2, 166, 'Fitri Susanto', '8A'),
(2, 167, 'Gilang Susanto', '8A'),
(2, 168, 'Hana Susanto', '8A'),
(2, 169, 'Indra Susanto', '8A'),
(2, 170, 'Joko Susanto', '8A'),
(2, 171, 'Kiki Susanto', '8A'),
(2, 172, 'Lestari Susanto', '8A'),
(2, 173, 'Maya Susanto', '8A'),
(2, 174, 'Naufal Susanto', '8A'),
(2, 175, 'Olivia Susanto', '8A'),
(2, 176, 'Putra Susanto', '8A'),
(2, 177, 'Qori Susanto', '8A'),
(2, 178, 'Rizky Susanto', '8A'),
(2, 179, 'Siti Susanto', '8A'),
(2, 180, 'Tegar Susanto', '8A'),
(2, 181, 'Umar Susanto', '8B'),
(2, 182, 'Vina Susanto', '8B'),
(2, 183, 'Wahyu Susanto', '8B'),
(2, 184, 'Yusuf Susanto', '8B'),
(2, 185, 'Zahra Susanto', '8B'),
(2, 186, 'Agus Susanto', '8B'),
(2, 187, 'Bayu Susanto', '8B'),
(2, 188, 'Cahya Susanto', '8B'),
(2, 189, 'Dimas Susanto', '8B'),
(2, 190, 'Erika Susanto', '8B'),
(2, 191, 'Farhan Susanto', '8B'),
(2, 192, 'Gita Susanto', '8B'),
(2, 193, 'Hendra Susanto', '8B'),
(2, 194, 'Intan Susanto', '8B'),
(2, 195, 'Jihan Susanto', '8B'),
(2, 196, 'Kevin Susanto', '8B'),
(2, 197, 'Laila Susanto', '8B'),
(2, 198, 'Miko Susanto', '8B'),
(2, 199, 'Nadia Susanto', '8B'),
(2, 200, 'Oki Susanto', '8B'),
(2, 201, 'Andi Utomo', '8C'),
(2, 202, 'Budi Utomo', '8C'),
(2, 203, 'Citra Utomo', '8C'),
(2, 204, 'Dewi Utomo', '8C'),
(2, 205, 'Eko Utomo', '8C'),
(2, 206, 'Fitri Utomo', '8C'),
(2, 207, 'Gilang Utomo', '8C'),
(2, 208, 'Hana Utomo', '8C'),
(2, 209, 'Indra Utomo', '8C'),
(2, 210, 'Joko Utomo', '8C'),
(2, 211, 'Kiki Utomo', '8C'),
(2, 212, 'Lestari Utomo', '8C'),
(2, 213, 'Maya Utomo', '8C'),
(2, 214, 'Naufal Utomo', '8C'),
(2, 215, 'Olivia Utomo', '8C'),
(2, 216, 'Putra Utomo', '8C'),
(2, 217, 'Qori Utomo', '8C'),
(2, 218, 'Rizky Utomo', '8C'),
(2, 219, 'Siti Utomo', '8C'),
(2, 220, 'Tegar Utomo', '8C'),
(2, 221, 'Umar Utomo', '8D'),
(2, 222, 'Vina Utomo', '8D'),
(2, 223, 'Wahyu Utomo', '8D'),
(2, 224, 'Yusuf Utomo', '8D'),
(2, 225, 'Zahra Utomo', '8D'),
(2, 226, 'Agus Utomo', '8D'),
(2, 227, 'Bayu Utomo', '8D'),
(2, 228, 'Cahya Utomo', '8D'),
(2, 229, 'Dimas Utomo', '8D'),
(2, 230, 'Erika Utomo', '8D'),
(2, 231, 'Farhan Utomo', '8D'),
(2, 232, 'Gita Utomo', '8D'),
(2, 233, 'Hendra Utomo', '8D'),
(2, 234, 'Intan Utomo', '8D'),
(2, 235, 'Jihan Utomo', '8D'),
(2, 236, 'Kevin Utomo', '8D'),
(2, 237, 'Laila Utomo', '8D'),
(2, 238, 'Miko Utomo', '8D'),
(2, 239, 'Nadia Utomo', '8D'),
(2, 240, 'Oki Utomo', '8D'),
(2, 241, 'Andi Rahman', '8E'),
(2, 242, 'Budi Rahman', '8E'),
(2, 243, 'Citra Rahman', '8E'),
(2, 244, 'Dewi Rahman', '8E'),
(2, 245, 'Eko Rahman', '8E'),
(2, 246, 'Fitri Rahman', '8E'),
(2, 247, 'Gilang Rahman', '8E'),
(2, 248, 'Hana Rahman', '8E'),
(2, 249, 'Indra Rahman', '8E'),
(2, 250, 'Joko Rahman', '8E'),
(2, 251, 'Kiki Rahman', '8E'),
(2, 252, 'Lestari Rahman', '8E'),
(2, 253, 'Maya Rahman', '8E'),
(2, 254, 'Naufal Rahman', '8E'),
(2, 255, 'Olivia Rahman', '8E'),
(2, 256, 'Putra Rahman', '8E'),
(2, 257, 'Qori Rahman', '8E'),
(2, 258, 'Rizky Rahman', '8E'),
(2, 259, 'Siti Rahman', '8E'),
(2, 260, 'Tegar Rahman', '8E'),
(2, 261, 'Umar Rahman', '8F'),
(2, 262, 'Vina Rahman', '8F'),
(2, 263, 'Wahyu Rahman', '8F'),
(2, 264, 'Yusuf Rahman', '8F'),
(2, 265, 'Zahra Rahman', '8F'),
(2, 266, 'Agus Rahman', '8F'),
(2, 267, 'Bayu Rahman', '8F'),
(2, 268, 'Cahya Rahman', '8F'),
(2, 269, 'Dimas Rahman', '8F'),
(2, 270, 'Erika Rahman', '8F'),
(2, 271, 'Farhan Rahman', '8F'),
(2, 272, 'Gita Rahman', '8F'),
(2, 273, 'Hendra Rahman', '8F'),
(2, 274, 'Intan Rahman', '8F'),
(2, 275, 'Jihan Rahman', '8F'),
(2, 276, 'Kevin Rahman', '8F'),
(2, 277, 'Laila Rahman', '8F'),
(2, 278, 'Miko Rahman', '8F'),
(2, 279, 'Nadia Rahman', '8F'),
(2, 280, 'Oki Rahman', '8F'),
(2, 281, 'Andi Setiawan', '8G'),
(2, 282, 'Budi Setiawan', '8G'),
(2, 283, 'Citra Setiawan', '8G'),
(2, 284, 'Dewi Setiawan', '8G'),
(2, 285, 'Eko Setiawan', '8G'),
(2, 286, 'Fitri Setiawan', '8G'),
(2, 287, 'Gilang Setiawan', '8G'),
(2, 288, 'Hana Setiawan', '8G'),
(2, 289, 'Indra Setiawan', '8G'),
(2, 290, 'Joko Setiawan', '8G'),
(2, 291, 'Kiki Setiawan', '8G'),
(2, 292, 'Lestari Setiawan', '8G'),
(2, 293, 'Maya Setiawan', '8G'),
(2, 294, 'Naufal Setiawan', '8G'),
(2, 295, 'Olivia Setiawan', '8G'),
(2, 296, 'Putra Setiawan', '8G'),
(2, 297, 'Qori Setiawan', '8G'),
(2, 298, 'Rizky Setiawan', '8G'),
(2, 299, 'Siti Setiawan', '8G'),
(2, 300, 'Tegar Setiawan', '8G'),
(2, 301, 'Umar Setiawan', '8H'),
(2, 302, 'Vina Setiawan', '8H'),
(2, 303, 'Wahyu Setiawan', '8H'),
(2, 304, 'Yusuf Setiawan', '8H'),
(2, 305, 'Zahra Setiawan', '8H'),
(2, 306, 'Agus Setiawan', '8H'),
(2, 307, 'Bayu Setiawan', '8H'),
(2, 308, 'Cahya Setiawan', '8H'),
(2, 309, 'Dimas Setiawan', '8H'),
(2, 310, 'Erika Setiawan', '8H'),
(2, 311, 'Farhan Setiawan', '8H'),
(2, 312, 'Gita Setiawan', '8H'),
(2, 313, 'Hendra Setiawan', '8H'),
(2, 314, 'Intan Setiawan', '8H'),
(2, 315, 'Jihan Setiawan', '8H'),
(2, 316, 'Kevin Setiawan', '8H'),
(2, 317, 'Laila Setiawan', '8H'),
(2, 318, 'Miko Setiawan', '8H'),
(2, 319, 'Nadia Setiawan', '8H'),
(2, 320, 'Oki Setiawan', '8H'),
(2, 321, 'Andi Firmansyah', '9A'),
(2, 322, 'Budi Firmansyah', '9A'),
(2, 323, 'Citra Firmansyah', '9A'),
(2, 324, 'Dewi Firmansyah', '9A'),
(2, 325, 'Eko Firmansyah', '9A'),
(2, 326, 'Fitri Firmansyah', '9A'),
(2, 327, 'Gilang Firmansyah', '9A'),
(2, 328, 'Hana Firmansyah', '9A'),
(2, 329, 'Indra Firmansyah', '9A'),
(2, 330, 'Joko Firmansyah', '9A'),
(2, 331, 'Kiki Firmansyah', '9A'),
(2, 332, 'Lestari Firmansyah', '9A'),
(2, 333, 'Maya Firmansyah', '9A'),
(2, 334, 'Naufal Firmansyah', '9A'),
(2, 335, 'Olivia Firmansyah', '9A'),
(2, 336, 'Putra Firmansyah', '9A'),
(2, 337, 'Qori Firmansyah', '9A'),
(2, 338, 'Rizky Firmansyah', '9A'),
(2, 339, 'Siti Firmansyah', '9A'),
(2, 340, 'Tegar Firmansyah', '9A'),
(2, 341, 'Umar Firmansyah', '9B'),
(2, 342, 'Vina Firmansyah', '9B'),
(2, 343, 'Wahyu Firmansyah', '9B'),
(2, 344, 'Yusuf Firmansyah', '9B'),
(2, 345, 'Zahra Firmansyah', '9B'),
(2, 346, 'Agus Firmansyah', '9B'),
(2, 347, 'Bayu Firmansyah', '9B'),
(2, 348, 'Cahya Firmansyah', '9B'),
(2, 349, 'Dimas Firmansyah', '9B'),
(2, 350, 'Erika Firmansyah', '9B'),
(2, 351, 'Farhan Firmansyah', '9B'),
(2, 352, 'Gita Firmansyah', '9B'),
(2, 353, 'Hendra Firmansyah', '9B'),
(2, 354, 'Intan Firmansyah', '9B'),
(2, 355, 'Jihan Firmansyah', '9B'),
(2, 356, 'Kevin Firmansyah', '9B'),
(2, 357, 'Laila Firmansyah', '9B'),
(2, 358, 'Miko Firmansyah', '9B'),
(2, 359, 'Nadia Firmansyah', '9B'),
(2, 360, 'Oki Firmansyah', '9B'),
(2, 361, 'Andi Ramadhan', '9C'),
(2, 362, 'Budi Ramadhan', '9C'),
(2, 363, 'Citra Ramadhan', '9C'),
(2, 364, 'Dewi Ramadhan', '9C'),
(2, 365, 'Eko Ramadhan', '9C'),
(2, 366, 'Fitri Ramadhan', '9C'),
(2, 367, 'Gilang Ramadhan', '9C'),
(2, 368, 'Hana Ramadhan', '9C'),
(2, 369, 'Indra Ramadhan', '9C'),
(2, 370, 'Joko Ramadhan', '9C'),
(2, 371, 'Kiki Ramadhan', '9C'),
(2, 372, 'Lestari Ramadhan', '9C'),
(2, 373, 'Maya Ramadhan', '9C'),
(2, 374, 'Naufal Ramadhan', '9C'),
(2, 375, 'Olivia Ramadhan', '9C'),
(2, 376, 'Putra Ramadhan', '9C'),
(2, 377, 'Qori Ramadhan', '9C'),
(2, 378, 'Rizky Ramadhan', '9C'),
(2, 379, 'Siti Ramadhan', '9C'),
(2, 380, 'Tegar Ramadhan', '9C'),
(2, 381, 'Umar Ramadhan', '9D'),
(2, 382, 'Vina Ramadhan', '9D'),
(2, 383, 'Wahyu Ramadhan', '9D'),
(2, 384, 'Yusuf Ramadhan', '9D'),
(2, 385, 'Zahra Ramadhan', '9D'),
(2, 386, 'Agus Ramadhan', '9D'),
(2, 387, 'Bayu Ramadhan', '9D'),
(2, 388, 'Cahya Ramadhan', '9D'),
(2, 389, 'Dimas Ramadhan', '9D'),
(2, 390, 'Erika Ramadhan', '9D'),
(2, 391, 'Farhan Ramadhan', '9D'),
(2, 392, 'Gita Ramadhan', '9D'),
(2, 393, 'Hendra Ramadhan', '9D'),
(2, 394, 'Intan Ramadhan', '9D'),
(2, 395, 'Jihan Ramadhan', '9D'),
(2, 396, 'Kevin Ramadhan', '9D'),
(2, 397, 'Laila Ramadhan', '9D'),
(2, 398, 'Miko Ramadhan', '9D'),
(2, 399, 'Nadia Ramadhan', '9D'),
(2, 400, 'Oki Ramadhan', '9D'),
(2, 401, 'Andi Handayani', '9E'),
(2, 402, 'Budi Handayani', '9E'),
(2, 403, 'Citra Handayani', '9E'),
(2, 404, 'Dewi Handayani', '9E'),
(2, 405, 'Eko Handayani', '9E'),
(2, 406, 'Fitri Handayani', '9E'),
(2, 407, 'Gilang Handayani', '9E'),
(2, 408, 'Hana Handayani', '9E'),
(2, 409, 'Indra Handayani', '9E'),
(2, 410, 'Joko Handayani', '9E'),
(2, 411, 'Kiki Handayani', '9E'),
(2, 412, 'Lestari Handayani', '9E'),
(2, 413, 'Maya Handayani', '9E'),
(2, 414, 'Naufal Handayani', '9E'),
(2, 415, 'Olivia Handayani', '9E'),
(2, 416, 'Putra Handayani', '9E'),
(2, 417, 'Qori Handayani', '9E'),
(2, 418, 'Rizky Handayani', '9E'),
(2, 419, 'Siti Handayani', '9E'),
(2, 420, 'Tegar Handayani', '9E'),
(2, 421, 'Umar Handayani', '9F'),
(2, 422, 'Vina Handayani', '9F'),
(2, 423, 'Wahyu Handayani', '9F'),
(2, 424, 'Yusuf Handayani', '9F'),
(2, 425, 'Zahra Handayani', '9F'),
(2, 426, 'Agus Handayani', '9F'),
(2, 427, 'Bayu Handayani', '9F'),
(2, 428, 'Cahya Handayani', '9F'),
(2, 429, 'Dimas Handayani', '9F'),
(2, 430, 'Erika Handayani', '9F'),
(2, 431, 'Farhan Handayani', '9F'),
(2, 432, 'Gita Handayani', '9F'),
(2, 433, 'Hendra Handayani', '9F'),
(2, 434, 'Intan Handayani', '9F'),
(2, 435, 'Jihan Handayani', '9F'),
(2, 436, 'Kevin Handayani', '9F'),
(2, 437, 'Laila Handayani', '9F'),
(2, 438, 'Miko Handayani', '9F'),
(2, 439, 'Nadia Handayani', '9F'),
(2, 440, 'Oki Handayani', '9F'),
(2, 441, 'Andi Wibowo', '9G'),
(2, 442, 'Budi Wibowo', '9G'),
(2, 443, 'Citra Wibowo', '9G'),
(2, 444, 'Dewi Wibowo', '9G'),
(2, 445, 'Eko Wibowo', '9G'),
(2, 446, 'Fitri Wibowo', '9G'),
(2, 447, 'Gilang Wibowo', '9G'),
(2, 448, 'Hana Wibowo', '9G'),
(2, 449, 'Indra Wibowo', '9G'),
(2, 450, 'Joko Wibowo', '9G'),
(2, 451, 'Kiki Wibowo', '9G'),
(2, 452, 'Lestari Wibowo', '9G'),
(2, 453, 'Maya Wibowo', '9G'),
(2, 454, 'Naufal Wibowo', '9G'),
(2, 455, 'Olivia Wibowo', '9G'),
(2, 456, 'Putra Wibowo', '9G'),
(2, 457, 'Qori Wibowo', '9G'),
(2, 458, 'Rizky Wibowo', '9G'),
(2, 459, 'Siti Wibowo', '9G'),
(2, 460, 'Tegar Wibowo', '9G'),
(2, 461, 'Umar Wibowo', '9H'),
(2, 462, 'Vina Wibowo', '9H'),
(2, 463, 'Wahyu Wibowo', '9H'),
(2, 464, 'Yusuf Wibowo', '9H'),
(2, 465, 'Zahra Wibowo', '9H'),
(2, 466, 'Agus Wibowo', '9H'),
(2, 467, 'Bayu Wibowo', '9H'),
(2, 468, 'Cahya Wibowo', '9H'),
(2, 469, 'Dimas Wibowo', '9H'),
(2, 470, 'Erika Wibowo', '9H'),
(2, 471, 'Farhan Wibowo', '9H'),
(2, 472, 'Gita Wibowo', '9H'),
(2, 473, 'Hendra Wibowo', '9H'),
(2, 474, 'Intan Wibowo', '9H'),
(2, 475, 'Jihan Wibowo', '9H'),
(2, 476, 'Kevin Wibowo', '9H'),
(2, 477, 'Laila Wibowo', '9H'),
(2, 478, 'Miko Wibowo', '9H'),
(2, 479, 'Nadia Wibowo', '9H'),
(2, 480, 'Oki Wibowo', '9H'),
(3, 1, 'Andi Purnomo', '10A'),
(3, 2, 'Budi Purnomo', '10A'),
(3, 3, 'Citra Purnomo', '10A'),
(3, 4, 'Dewi Purnomo', '10A'),
(3, 5, 'Eko Purnomo', '10A'),
(3, 6, 'Fitri Purnomo', '10A'),
(3, 7, 'Gilang Purnomo', '10A'),
(3, 8, 'Hana Purnomo', '10A'),
(3, 9, 'Indra Purnomo', '10A'),
(3, 10, 'Joko Purnomo', '10A'),
(3, 11, 'Kiki Purnomo', '10A'),
(3, 12, 'Lestari Purnomo', '10A'),
(3, 13, 'Maya Purnomo', '10A'),
(3, 14, 'Naufal Purnomo', '10A'),
(3, 15, 'Olivia Purnomo', '10A'),
(3, 16, 'Putra Purnomo', '10A'),
(3, 17, 'Qori Purnomo', '10A'),
(3, 18, 'Rizky Purnomo', '10A'),
(3, 19, 'Siti Purnomo', '10A'),
(3, 20, 'Tegar Purnomo', '10A'),
(3, 21, 'Umar Purnomo', '10B'),
(3, 22, 'Vina Purnomo', '10B'),
(3, 23, 'Wahyu Purnomo', '10B'),
(3, 24, 'Yusuf Purnomo', '10B'),
(3, 25, 'Zahra Purnomo', '10B'),
(3, 26, 'Agus Purnomo', '10B'),
(3, 27, 'Bayu Purnomo', '10B'),
(3, 28, 'Cahya Purnomo', '10B'),
(3, 29, 'Dimas Purnomo', '10B'),
(3, 30, 'Erika Purnomo', '10B'),
(3, 31, 'Farhan Purnomo', '10B'),
(3, 32, 'Gita Purnomo', '10B'),
(3, 33, 'Hendra Purnomo', '10B'),
(3, 34, 'Intan Purnomo', '10B'),
(3, 35, 'Jihan Purnomo', '10B'),
(3, 36, 'Kevin Purnomo', '10B'),
(3, 37, 'Laila Purnomo', '10B'),
(3, 38, 'Miko Purnomo', '10B'),
(3, 39, 'Nadia Purnomo', '10B'),
(3, 40, 'Oki Purnomo', '10B'),
(3, 41, 'Andi Siregar', '10C'),
(3, 42, 'Budi Siregar', '10C'),
(3, 43, 'Citra Siregar', '10C'),
(3, 44, 'Dewi Siregar', '10C'),
(3, 45, 'Eko Siregar', '10C'),
(3, 46, 'Fitri Siregar', '10C'),
(3, 47, 'Gilang Siregar', '10C'),
(3, 48, 'Hana Siregar', '10C'),
(3, 49, 'Indra Siregar', '10C'),
(3, 50, 'Joko Siregar', '10C'),
(3, 51, 'Kiki Siregar', '10C'),
(3, 52, 'Lestari Siregar', '10C'),
(3, 53, 'Maya Siregar', '10C'),
(3, 54, 'Naufal Siregar', '10C'),
(3, 55, 'Olivia Siregar', '10C'),
(3, 56, 'Putra Siregar', '10C'),
(3, 57, 'Qori Siregar', '10C'),
(3, 58, 'Rizky Siregar', '10C'),
(3, 59, 'Siti Siregar', '10C'),
(3, 60, 'Tegar Siregar', '10C'),
(3, 61, 'Umar Siregar', '10D'),
(3, 62, 'Vina Siregar', '10D'),
(3, 63, 'Wahyu Siregar', '10D'),
(3, 64, 'Yusuf Siregar', '10D'),
(3, 65, 'Zahra Siregar', '10D'),
(3, 66, 'Agus Siregar', '10D'),
(3, 67, 'Bayu Siregar', '10D'),
(3, 68, 'Cahya Siregar', '10D'),
(3, 69, 'Dimas Siregar', '10D'),
(3, 70, 'Erika Siregar', '10D'),
(3, 71, 'Farhan Siregar', '10D'),
(3, 72, 'Gita Siregar', '10D'),
(3, 73, 'Hendra Siregar', '10D'),
(3, 74, 'Intan Siregar', '10D'),
(3, 75, 'Jihan Siregar', '10D'),
(3, 76, 'Kevin Siregar', '10D'),
(3, 77, 'Laila Siregar', '10D'),
(3, 78, 'Miko Siregar', '10D'),
(3, 79, 'Nadia Siregar', '10D'),
(3, 80, 'Oki Siregar', '10D'),
(3, 81, 'Andi Lubis', '10E'),
(3, 82, 'Budi Lubis', '10E'),
(3, 83, 'Citra Lubis', '10E'),
(3, 84, 'Dewi Lubis', '10E'),
(3, 85, 'Eko Lubis', '10E'),
(3, 86, 'Fitri Lubis', '10E'),
(3, 87, 'Gilang Lubis', '10E'),
(3, 88, 'Hana Lubis', '10E'),
(3, 89, 'Indra Lubis', '10E'),
(3, 90, 'Joko Lubis', '10E'),
(3, 91, 'Kiki Lubis', '10E'),
(3, 92, 'Lestari Lubis', '10E'),
(3, 93, 'Maya Lubis', '10E'),
(3, 94, 'Naufal Lubis', '10E'),
(3, 95, 'Olivia Lubis', '10E'),
(3, 96, 'Putra Lubis', '10E'),
(3, 97, 'Qori Lubis', '10E'),
(3, 98, 'Rizky Lubis', '10E'),
(3, 99, 'Siti Lubis', '10E'),
(3, 100, 'Tegar Lubis', '10E'),
(3, 101, 'Umar Lubis', '10F'),
(3, 102, 'Vina Lubis', '10F'),
(3, 103, 'Wahyu Lubis', '10F'),
(3, 104, 'Yusuf Lubis', '10F'),
(3, 105, 'Zahra Lubis', '10F'),
(3, 106, 'Agus Lubis', '10F'),
(3, 107, 'Bayu Lubis', '10F'),
(3, 108, 'Cahya Lubis', '10F'),
(3, 109, 'Dimas Lubis', '10F'),
(3, 110, 'Erika Lubis', '10F'),
(3, 111, 'Farhan Lubis', '10F'),
(3, 112, 'Gita Lubis', '10F'),
(3, 113, 'Hendra Lubis', '10F'),
(3, 114, 'Intan Lubis', '10F'),
(3, 115, 'Jihan Lubis', '10F'),
(3, 116, 'Kevin Lubis', '10F'),
(3, 117, 'Laila Lubis', '10F'),
(3, 118, 'Miko Lubis', '10F'),
(3, 119, 'Nadia Lubis', '10F'),
(3, 120, 'Oki Lubis', '10F'),
(3, 121, 'Andi Harahap', '10G'),
(3, 122, 'Budi Harahap', '10G'),
(3, 123, 'Citra Harahap', '10G'),
(3, 124, 'Dewi Harahap', '10G'),
(3, 125, 'Eko Harahap', '10G'),
(3, 126, 'Fitri Harahap', '10G'),
(3, 127, 'Gilang Harahap', '10G'),
(3, 128, 'Hana Harahap', '10G'),
(3, 129, 'Indra Harahap', '10G'),
(3, 130, 'Joko Harahap', '10G'),
(3, 131, 'Kiki Harahap', '10G'),
(3, 132, 'Lestari Harahap', '10G'),
(3, 133, 'Maya Harahap', '10G'),
(3, 134, 'Naufal Harahap', '10G'),
(3, 135, 'Olivia Harahap', '10G'),
(3, 136, 'Putra Harahap', '10G'),
(3, 137, 'Qori Harahap', '10G'),
(3, 138, 'Rizky Harahap', '10G'),
(3, 139, 'Siti Harahap', '10G'),
(3, 140, 'Tegar Harahap', '10G'),
(3, 141, 'Umar Harahap', '10H'),
(3, 142, 'Vina Harahap', '10H'),
(3, 143, 'Wahyu Harahap', '10H'),
(3, 144, 'Yusuf Harahap', '10H'),
(3, 145, 'Zahra Harahap', '10H'),
(3, 146, 'Agus Harahap', '10H'),
(3, 147, 'Bayu Harahap', '10H'),
(3, 148, 'Cahya Harahap', '10H'),
(3, 149, 'Dimas Harahap', '10H'),
(3, 150, 'Erika Harahap', '10H'),
(3, 151, 'Farhan Harahap', '10H'),
(3, 152, 'Gita Harahap', '10H'),
(3, 153, 'Hendra Harahap', '10H'),
(3, 154, 'Intan Harahap', '10H'),
(3, 155, 'Jihan Harahap', '10H'),
(3, 156, 'Kevin Harahap', '10H'),
(3, 157, 'Laila Harahap', '10H'),
(3, 158, 'Miko Harahap', '10H'),
(3, 159, 'Nadia Harahap', '10H'),
(3, 160, 'Oki Harahap', '10H'),
(3, 161, 'Andi Nasution', '10I'),
(3, 162, 'Budi Nasution', '10I'),
(3, 163, 'Citra Nasution', '10I'),
(3, 164, 'Dewi Nasution', '10I'),
(3, 165, 'Eko Nasution', '10I'),
(3, 166, 'Fitri Nasution', '10I'),
(3, 167, 'Gilang Nasution', '10I'),
(3, 168, 'Hana Nasution', '10I'),
(3, 169, 'Indra Nasution', '10I'),
(3, 170, 'Joko Nasution', '10I'),
(3, 171, 'Kiki Nasution', '10I'),
(3, 172, 'Lestari Nasution', '10I'),
(3, 173, 'Maya Nasution', '10I'),
(3, 174, 'Naufal Nasution', '10I'),
(3, 175, 'Olivia Nasution', '10I'),
(3, 176, 'Putra Nasution', '10I'),
(3, 177, 'Qori Nasution', '10I'),
(3, 178, 'Rizky Nasution', '10I'),
(3, 179, 'Siti Nasution', '10I'),
(3, 180, 'Tegar Nasution', '10I'),
(3, 181, 'Umar Nasution', '10J'),
(3, 182, 'Vina Nasution', '10J'),
(3, 183, 'Wahyu Nasution', '10J'),
(3, 184, 'Yusuf Nasution', '10J'),
(3, 185, 'Zahra Nasution', '10J'),
(3, 186, 'Agus Nasution', '10J'),
(3, 187, 'Bayu Nasution', '10J'),
(3, 188, 'Cahya Nasution', '10J'),
(3, 189, 'Dimas Nasution', '10J'),
(3, 190, 'Erika Nasution', '10J'),
(3, 191, 'Farhan Nasution', '10J'),
(3, 192, 'Gita Nasution', '10J'),
(3, 193, 'Hendra Nasution', '10J'),
(3, 194, 'Intan Nasution', '10J'),
(3, 195, 'Jihan Nasution', '10J'),
(3, 196, 'Kevin Nasution', '10J'),
(3, 197, 'Laila Nasution', '10J'),
(3, 198, 'Miko Nasution', '10J'),
(3, 199, 'Nadia Nasution', '10J'),
(3, 200, 'Oki Nasution', '10J'),
(3, 201, 'Andi Simanjuntak', '10K'),
(3, 202, 'Budi Simanjuntak', '10K'),
(3, 203, 'Citra Simanjuntak', '10K'),
(3, 204, 'Dewi Simanjuntak', '10K'),
(3, 205, 'Eko Simanjuntak', '10K'),
(3, 206, 'Fitri Simanjuntak', '10K'),
(3, 207, 'Gilang Simanjuntak', '10K'),
(3, 208, 'Hana Simanjuntak', '10K'),
(3, 209, 'Indra Simanjuntak', '10K'),
(3, 210, 'Joko Simanjuntak', '10K'),
(3, 211, 'Kiki Simanjuntak', '10K'),
(3, 212, 'Lestari Simanjuntak', '10K'),
(3, 213, 'Maya Simanjuntak', '10K'),
(3, 214, 'Naufal Simanjuntak', '10K'),
(3, 215, 'Olivia Simanjuntak', '10K'),
(3, 216, 'Putra Simanjuntak', '10K'),
(3, 217, 'Qori Simanjuntak', '10K'),
(3, 218, 'Rizky Simanjuntak', '10K'),
(3, 219, 'Siti Simanjuntak', '10K'),
(3, 220, 'Tegar Simanjuntak', '10K'),
(3, 221, 'Umar Simanjuntak', '10L'),
(3, 222, 'Vina Simanjuntak', '10L'),
(3, 223, 'Wahyu Simanjuntak', '10L'),
(3, 224, 'Yusuf Simanjuntak', '10L'),
(3, 225, 'Zahra Simanjuntak', '10L'),
(3, 226, 'Agus Simanjuntak', '10L'),
(3, 227, 'Bayu Simanjuntak', '10L'),
(3, 228, 'Cahya Simanjuntak', '10L'),
(3, 229, 'Dimas Simanjuntak', '10L'),
(3, 230, 'Erika Simanjuntak', '10L'),
(3, 231, 'Farhan Simanjuntak', '10L'),
(3, 232, 'Gita Simanjuntak', '10L'),
(3, 233, 'Hendra Simanjuntak', '10L'),
(3, 234, 'Intan Simanjuntak', '10L'),
(3, 235, 'Jihan Simanjuntak', '10L'),
(3, 236, 'Kevin Simanjuntak', '10L'),
(3, 237, 'Laila Simanjuntak', '10L'),
(3, 238, 'Miko Simanjuntak', '10L'),
(3, 239, 'Nadia Simanjuntak', '10L'),
(3, 240, 'Oki Simanjuntak', '10L'),
(3, 241, 'Andi Hutapea', '11A'),
(3, 242, 'Budi Hutapea', '11A'),
(3, 243, 'Citra Hutapea', '11A'),
(3, 244, 'Dewi Hutapea', '11A'),
(3, 245, 'Eko Hutapea', '11A'),
(3, 246, 'Fitri Hutapea', '11A'),
(3, 247, 'Gilang Hutapea', '11A'),
(3, 248, 'Hana Hutapea', '11A'),
(3, 249, 'Indra Hutapea', '11A'),
(3, 250, 'Joko Hutapea', '11A'),
(3, 251, 'Kiki Hutapea', '11A'),
(3, 252, 'Lestari Hutapea', '11A'),
(3, 253, 'Maya Hutapea', '11A'),
(3, 254, 'Naufal Hutapea', '11A'),
(3, 255, 'Olivia Hutapea', '11A'),
(3, 256, 'Putra Hutapea', '11A'),
(3, 257, 'Qori Hutapea', '11A'),
(3, 258, 'Rizky Hutapea', '11A'),
(3, 259, 'Siti Hutapea', '11A'),
(3, 260, 'Tegar Hutapea', '11A'),
(3, 261, 'Umar Hutapea', '11B'),
(3, 262, 'Vina Hutapea', '11B'),
(3, 263, 'Wahyu Hutapea', '11B'),
(3, 264, 'Yusuf Hutapea', '11B'),
(3, 265, 'Zahra Hutapea', '11B'),
(3, 266, 'Agus Hutapea', '11B'),
(3, 267, 'Bayu Hutapea', '11B'),
(3, 268, 'Cahya Hutapea', '11B'),
(3, 269, 'Dimas Hutapea', '11B'),
(3, 270, 'Erika Hutapea', '11B'),
(3, 271, 'Farhan Hutapea', '11B'),
(3, 272, 'Gita Hutapea', '11B'),
(3, 273, 'Hendra Hutapea', '11B'),
(3, 274, 'Intan Hutapea', '11B'),
(3, 275, 'Jihan Hutapea', '11B'),
(3, 276, 'Kevin Hutapea', '11B'),
(3, 277, 'Laila Hutapea', '11B'),
(3, 278, 'Miko Hutapea', '11B'),
(3, 279, 'Nadia Hutapea', '11B'),
(3, 280, 'Oki Hutapea', '11B'),
(3, 281, 'Andi Sihombing', '11C'),
(3, 282, 'Budi Sihombing', '11C'),
(3, 283, 'Citra Sihombing', '11C'),
(3, 284, 'Dewi Sihombing', '11C'),
(3, 285, 'Eko Sihombing', '11C'),
(3, 286, 'Fitri Sihombing', '11C'),
(3, 287, 'Gilang Sihombing', '11C'),
(3, 288, 'Hana Sihombing', '11C'),
(3, 289, 'Indra Sihombing', '11C'),
(3, 290, 'Joko Sihombing', '11C'),
(3, 291, 'Kiki Sihombing', '11C'),
(3, 292, 'Lestari Sihombing', '11C'),
(3, 293, 'Maya Sihombing', '11C'),
(3, 294, 'Naufal Sihombing', '11C'),
(3, 295, 'Olivia Sihombing', '11C'),
(3, 296, 'Putra Sihombing', '11C'),
(3, 297, 'Qori Sihombing', '11C'),
(3, 298, 'Rizky Sihombing', '11C'),
(3, 299, 'Siti Sihombing', '11C'),
(3, 300, 'Tegar Sihombing', '11C'),
(3, 301, 'Umar Sihombing', '11D'),
(3, 302, 'Vina Sihombing', '11D'),
(3, 303, 'Wahyu Sihombing', '11D'),
(3, 304, 'Yusuf Sihombing', '11D'),
(3, 305, 'Zahra Sihombing', '11D'),
(3, 306, 'Agus Sihombing', '11D'),
(3, 307, 'Bayu Sihombing', '11D'),
(3, 308, 'Cahya Sihombing', '11D'),
(3, 309, 'Dimas Sihombing', '11D'),
(3, 310, 'Erika Sihombing', '11D'),
(3, 311, 'Farhan Sihombing', '11D'),
(3, 312, 'Gita Sihombing', '11D'),
(3, 313, 'Hendra Sihombing', '11D'),
(3, 314, 'Intan Sihombing', '11D'),
(3, 315, 'Jihan Sihombing', '11D'),
(3, 316, 'Kevin Sihombing', '11D'),
(3, 317, 'Laila Sihombing', '11D'),
(3, 318, 'Miko Sihombing', '11D'),
(3, 319, 'Nadia Sihombing', '11D'),
(3, 320, 'Oki Sihombing', '11D'),
(3, 321, 'Andi Gunawan', '11E'),
(3, 322, 'Budi Gunawan', '11E'),
(3, 323, 'Citra Gunawan', '11E'),
(3, 324, 'Dewi Gunawan', '11E'),
(3, 325, 'Eko Gunawan', '11E'),
(3, 326, 'Fitri Gunawan', '11E'),
(3, 327, 'Gilang Gunawan', '11E'),
(3, 328, 'Hana Gunawan', '11E'),
(3, 329, 'Indra Gunawan', '11E'),
(3, 330, 'Joko Gunawan', '11E'),
(3, 331, 'Kiki Gunawan', '11E'),
(3, 332, 'Lestari Gunawan', '11E'),
(3, 333, 'Maya Gunawan', '11E'),
(3, 334, 'Naufal Gunawan', '11E'),
(3, 335, 'Olivia Gunawan', '11E'),
(3, 336, 'Putra Gunawan', '11E'),
(3, 337, 'Qori Gunawan', '11E'),
(3, 338, 'Rizky Gunawan', '11E'),
(3, 339, 'Siti Gunawan', '11E'),
(3, 340, 'Tegar Gunawan', '11E'),
(3, 341, 'Umar Gunawan', '11F'),
(3, 342, 'Vina Gunawan', '11F'),
(3, 343, 'Wahyu Gunawan', '11F'),
(3, 344, 'Yusuf Gunawan', '11F'),
(3, 345, 'Zahra Gunawan', '11F'),
(3, 346, 'Agus Gunawan', '11F'),
(3, 347, 'Bayu Gunawan', '11F'),
(3, 348, 'Cahya Gunawan', '11F'),
(3, 349, 'Dimas Gunawan', '11F'),
(3, 350, 'Erika Gunawan', '11F'),
(3, 351, 'Farhan Gunawan', '11F'),
(3, 352, 'Gita Gunawan', '11F'),
(3, 353, 'Hendra Gunawan', '11F'),
(3, 354, 'Intan Gunawan', '11F'),
(3, 355, 'Jihan Gunawan', '11F'),
(3, 356, 'Kevin Gunawan', '11F'),
(3, 357, 'Laila Gunawan', '11F'),
(3, 358, 'Miko Gunawan', '11F'),
(3, 359, 'Nadia Gunawan', '11F'),
(3, 360, 'Oki Gunawan', '11F'),
(3, 361, 'Andi Halim', '11G'),
(3, 362, 'Budi Halim', '11G'),
(3, 363, 'Citra Halim', '11G'),
(3, 364, 'Dewi Halim', '11G'),
(3, 365, 'Eko Halim', '11G'),
(3, 366, 'Fitri Halim', '11G'),
(3, 367, 'Gilang Halim', '11G'),
(3, 368, 'Hana Halim', '11G'),
(3, 369, 'Indra Halim', '11G'),
(3, 370, 'Joko Halim', '11G'),
(3, 371, 'Kiki Halim', '11G'),
(3, 372, 'Lestari Halim', '11G'),
(3, 373, 'Maya Halim', '11G'),
(3, 374, 'Naufal Halim', '11G'),
(3, 375, 'Olivia Halim', '11G'),
(3, 376, 'Putra Halim', '11G'),
(3, 377, 'Qori Halim', '11G'),
(3, 378, 'Rizky Halim', '11G'),
(3, 379, 'Siti Halim', '11G'),
(3, 380, 'Tegar Halim', '11G'),
(3, 381, 'Umar Halim', '11H'),
(3, 382, 'Vina Halim', '11H'),
(3, 383, 'Wahyu Halim', '11H'),
(3, 384, 'Yusuf Halim', '11H'),
(3, 385, 'Zahra Halim', '11H'),
(3, 386, 'Agus Halim', '11H'),
(3, 387, 'Bayu Halim', '11H'),
(3, 388, 'Cahya Halim', '11H'),
(3, 389, 'Dimas Halim', '11H'),
(3, 390, 'Erika Halim', '11H'),
(3, 391, 'Farhan Halim', '11H'),
(3, 392, 'Gita Halim', '11H'),
(3, 393, 'Hendra Halim', '11H'),
(3, 394, 'Intan Halim', '11H'),
(3, 395, 'Jihan Halim', '11H'),
(3, 396, 'Kevin Halim', '11H'),
(3, 397, 'Laila Halim', '11H'),
(3, 398, 'Miko Halim', '11H'),
(3, 399, 'Nadia Halim', '11H'),
(3, 400, 'Oki Halim', '11H'),
(3, 401, 'Andi Tanjung', '11I'),
(3, 402, 'Budi Tanjung', '11I'),
(3, 403, 'Citra Tanjung', '11I'),
(3, 404, 'Dewi Tanjung', '11I'),
(3, 405, 'Eko Tanjung', '11I'),
(3, 406, 'Fitri Tanjung', '11I'),
(3, 407, 'Gilang Tanjung', '11I'),
(3, 408, 'Hana Tanjung', '11I'),
(3, 409, 'Indra Tanjung', '11I'),
(3, 410, 'Joko Tanjung', '11I'),
(3, 411, 'Kiki Tanjung', '11I'),
(3, 412, 'Lestari Tanjung', '11I'),
(3, 413, 'Maya Tanjung', '11I'),
(3, 414, 'Naufal Tanjung', '11I'),
(3, 415, 'Olivia Tanjung', '11I'),
(3, 416, 'Putra Tanjung', '11I'),
(3, 417, 'Qori Tanjung', '11I'),
(3, 418, 'Rizky Tanjung', '11I'),
(3, 419, 'Siti Tanjung', '11I'),
(3, 420, 'Tegar Tanjung', '11I'),
(3, 421, 'Umar Tanjung', '11J'),
(3, 422, 'Vina Tanjung', '11J'),
(3, 423, 'Wahyu Tanjung', '11J'),
(3, 424, 'Yusuf Tanjung', '11J'),
(3, 425, 'Zahra Tanjung', '11J'),
(3, 426, 'Agus Tanjung', '11J'),
(3, 427, 'Bayu Tanjung', '11J'),
(3, 428, 'Cahya Tanjung', '11J'),
(3, 429, 'Dimas Tanjung', '11J'),
(3, 430, 'Erika Tanjung', '11J'),
(3, 431, 'Farhan Tanjung', '11J'),
(3, 432, 'Gita Tanjung', '11J'),
(3, 433, 'Hendra Tanjung', '11J'),
(3, 434, 'Intan Tanjung', '11J'),
(3, 435, 'Jihan Tanjung', '11J'),
(3, 436, 'Kevin Tanjung', '11J'),
(3, 437, 'Laila Tanjung', '11J'),
(3, 438, 'Miko Tanjung', '11J'),
(3, 439, 'Nadia Tanjung', '11J'),
(3, 440, 'Oki Tanjung', '11J'),
(3, 441, 'Andi Maulana', '11K'),
(3, 442, 'Budi Maulana', '11K'),
(3, 443, 'Citra Maulana', '11K'),
(3, 444, 'Dewi Maulana', '11K'),
(3, 445, 'Eko Maulana', '11K'),
(3, 446, 'Fitri Maulana', '11K'),
(3, 447, 'Gilang Maulana', '11K'),
(3, 448, 'Hana Maulana', '11K'),
(3, 449, 'Indra Maulana', '11K'),
(3, 450, 'Joko Maulana', '11K'),
(3, 451, 'Kiki Maulana', '11K'),
(3, 452, 'Lestari Maulana', '11K'),
(3, 453, 'Maya Maulana', '11K'),
(3, 454, 'Naufal Maulana', '11K'),
(3, 455, 'Olivia Maulana', '11K'),
(3, 456, 'Putra Maulana', '11K'),
(3, 457, 'Qori Maulana', '11K'),
(3, 458, 'Rizky Maulana', '11K'),
(3, 459, 'Siti Maulana', '11K'),
(3, 460, 'Tegar Maulana', '11K'),
(3, 461, 'Umar Maulana', '11L'),
(3, 462, 'Vina Maulana', '11L'),
(3, 463, 'Wahyu Maulana', '11L'),
(3, 464, 'Yusuf Maulana', '11L'),
(3, 465, 'Zahra Maulana', '11L'),
(3, 466, 'Agus Maulana', '11L'),
(3, 467, 'Bayu Maulana', '11L'),
(3, 468, 'Cahya Maulana', '11L'),
(3, 469, 'Dimas Maulana', '11L'),
(3, 470, 'Erika Maulana', '11L'),
(3, 471, 'Farhan Maulana', '11L'),
(3, 472, 'Gita Maulana', '11L'),
(3, 473, 'Hendra Maulana', '11L'),
(3, 474, 'Intan Maulana', '11L'),
(3, 475, 'Jihan Maulana', '11L'),
(3, 476, 'Kevin Maulana', '11L'),
(3, 477, 'Laila Maulana', '11L'),
(3, 478, 'Miko Maulana', '11L'),
(3, 479, 'Nadia Maulana', '11L'),
(3, 480, 'Oki Maulana', '11L'),
(3, 481, 'Andi Kurniawan', '12A'),
(3, 482, 'Budi Kurniawan', '12A'),
(3, 483, 'Citra Kurniawan', '12A'),
(3, 484, 'Dewi Kurniawan', '12A'),
(3, 485, 'Eko Kurniawan', '12A'),
(3, 486, 'Fitri Kurniawan', '12A'),
(3, 487, 'Gilang Kurniawan', '12A'),
(3, 488, 'Hana Kurniawan', '12A'),
(3, 489, 'Indra Kurniawan', '12A'),
(3, 490, 'Joko Kurniawan', '12A'),
(3, 491, 'Kiki Kurniawan', '12A'),
(3, 492, 'Lestari Kurniawan', '12A'),
(3, 493, 'Maya Kurniawan', '12A'),
(3, 494, 'Naufal Kurniawan', '12A'),
(3, 495, 'Olivia Kurniawan', '12A'),
(3, 496, 'Putra Kurniawan', '12A'),
(3, 497, 'Qori Kurniawan', '12A'),
(3, 498, 'Rizky Kurniawan', '12A'),
(3, 499, 'Siti Kurniawan', '12A'),
(3, 500, 'Tegar Kurniawan', '12A'),
(3, 501, 'Umar Kurniawan', '12B'),
(3, 502, 'Vina Kurniawan', '12B'),
(3, 503, 'Wahyu Kurniawan', '12B'),
(3, 504, 'Yusuf Kurniawan', '12B'),
(3, 505, 'Zahra Kurniawan', '12B'),
(3, 506, 'Agus Kurniawan', '12B'),
(3, 507, 'Bayu Kurniawan', '12B'),
(3, 508, 'Cahya Kurniawan', '12B'),
(3, 509, 'Dimas Kurniawan', '12B'),
(3, 510, 'Erika Kurniawan', '12B'),
(3, 511, 'Farhan Kurniawan', '12B'),
(3, 512, 'Gita Kurniawan', '12B'),
(3, 513, 'Hendra Kurniawan', '12B'),
(3, 514, 'Intan Kurniawan', '12B'),
(3, 515, 'Jihan Kurniawan', '12B'),
(3, 516, 'Kevin Kurniawan', '12B'),
(3, 517, 'Laila Kurniawan', '12B'),
(3, 518, 'Miko Kurniawan', '12B'),
(3, 519, 'Nadia Kurniawan', '12B'),
(3, 520, 'Oki Kurniawan', '12B'),
(3, 521, 'Andi Hartono', '12C'),
(3, 522, 'Budi Hartono', '12C'),
(3, 523, 'Citra Hartono', '12C'),
(3, 524, 'Dewi Hartono', '12C'),
(3, 525, 'Eko Hartono', '12C'),
(3, 526, 'Fitri Hartono', '12C'),
(3, 527, 'Gilang Hartono', '12C'),
(3, 528, 'Hana Hartono', '12C'),
(3, 529, 'Indra Hartono', '12C'),
(3, 530, 'Joko Hartono', '12C'),
(3, 531, 'Kiki Hartono', '12C'),
(3, 532, 'Lestari Hartono', '12C'),
(3, 533, 'Maya Hartono', '12C'),
(3, 534, 'Naufal Hartono', '12C'),
(3, 535, 'Olivia Hartono', '12C'),
(3, 536, 'Putra Hartono', '12C'),
(3, 537, 'Qori Hartono', '12C'),
(3, 538, 'Rizky Hartono', '12C'),
(3, 539, 'Siti Hartono', '12C'),
(3, 540, 'Tegar Hartono', '12C'),
(3, 541, 'Umar Hartono', '12D'),
(3, 542, 'Vina Hartono', '12D'),
(3, 543, 'Wahyu Hartono', '12D'),
(3, 544, 'Yusuf Hartono', '12D'),
(3, 545, 'Zahra Hartono', '12D'),
(3, 546, 'Agus Hartono', '12D'),
(3, 547, 'Bayu Hartono', '12D'),
(3, 548, 'Cahya Hartono', '12D'),
(3, 549, 'Dimas Hartono', '12D'),
(3, 550, 'Erika Hartono', '12D'),
(3, 551, 'Farhan Hartono', '12D'),
(3, 552, 'Gita Hartono', '12D'),
(3, 553, 'Hendra Hartono', '12D'),
(3, 554, 'Intan Hartono', '12D'),
(3, 555, 'Jihan Hartono', '12D'),
(3, 556, 'Kevin Hartono', '12D'),
(3, 557, 'Laila Hartono', '12D'),
(3, 558, 'Miko Hartono', '12D'),
(3, 559, 'Nadia Hartono', '12D'),
(3, 560, 'Oki Hartono', '12D'),
(3, 561, 'Andi Suryadi', '12E'),
(3, 562, 'Budi Suryadi', '12E'),
(3, 563, 'Citra Suryadi', '12E'),
(3, 564, 'Dewi Suryadi', '12E'),
(3, 565, 'Eko Suryadi', '12E'),
(3, 566, 'Fitri Suryadi', '12E'),
(3, 567, 'Gilang Suryadi', '12E'),
(3, 568, 'Hana Suryadi', '12E'),
(3, 569, 'Indra Suryadi', '12E'),
(3, 570, 'Joko Suryadi', '12E'),
(3, 571, 'Kiki Suryadi', '12E'),
(3, 572, 'Lestari Suryadi', '12E'),
(3, 573, 'Maya Suryadi', '12E'),
(3, 574, 'Naufal Suryadi', '12E'),
(3, 575, 'Olivia Suryadi', '12E'),
(3, 576, 'Putra Suryadi', '12E'),
(3, 577, 'Qori Suryadi', '12E'),
(3, 578, 'Rizky Suryadi', '12E'),
(3, 579, 'Siti Suryadi', '12E'),
(3, 580, 'Tegar Suryadi', '12E'),
(3, 581, 'Umar Suryadi', '12F'),
(3, 582, 'Vina Suryadi', '12F'),
(3, 583, 'Wahyu Suryadi', '12F'),
(3, 584, 'Yusuf Suryadi', '12F'),
(3, 585, 'Zahra Suryadi', '12F'),
(3, 586, 'Agus Suryadi', '12F'),
(3, 587, 'Bayu Suryadi', '12F'),
(3, 588, 'Cahya Suryadi', '12F'),
(3, 589, 'Dimas Suryadi', '12F'),
(3, 590, 'Erika Suryadi', '12F'),
(3, 591, 'Farhan Suryadi', '12F'),
(3, 592, 'Gita Suryadi', '12F'),
(3, 593, 'Hendra Suryadi', '12F'),
(3, 594, 'Intan Suryadi', '12F'),
(3, 595, 'Jihan Suryadi', '12F'),
(3, 596, 'Kevin Suryadi', '12F'),
(3, 597, 'Laila Suryadi', '12F'),
(3, 598, 'Miko Suryadi', '12F'),
(3, 599, 'Nadia Suryadi', '12F'),
(3, 600, 'Oki Suryadi', '12F'),
(3, 601, 'Andi Anggraini', '12G'),
(3, 602, 'Budi Anggraini', '12G'),
(3, 603, 'Citra Anggraini', '12G'),
(3, 604, 'Dewi Anggraini', '12G'),
(3, 605, 'Eko Anggraini', '12G'),
(3, 606, 'Fitri Anggraini', '12G'),
(3, 607, 'Gilang Anggraini', '12G'),
(3, 608, 'Hana Anggraini', '12G'),
(3, 609, 'Indra Anggraini', '12G'),
(3, 610, 'Joko Anggraini', '12G'),
(3, 611, 'Kiki Anggraini', '12G'),
(3, 612, 'Lestari Anggraini', '12G'),
(3, 613, 'Maya Anggraini', '12G'),
(3, 614, 'Naufal Anggraini', '12G'),
(3, 615, 'Olivia Anggraini', '12G'),
(3, 616, 'Putra Anggraini', '12G'),
(3, 617, 'Qori Anggraini', '12G'),
(3, 618, 'Rizky Anggraini', '12G'),
(3, 619, 'Siti Anggraini', '12G'),
(3, 620, 'Tegar Anggraini', '12G'),
(3, 621, 'Umar Anggraini', '12H'),
(3, 622, 'Vina Anggraini', '12H'),
(3, 623, 'Wahyu Anggraini', '12H'),
(3, 624, 'Yusuf Anggraini', '12H'),
(3, 625, 'Zahra Anggraini', '12H'),
(3, 626, 'Agus Anggraini', '12H'),
(3, 627, 'Bayu Anggraini', '12H'),
(3, 628, 'Cahya Anggraini', '12H'),
(3, 629, 'Dimas Anggraini', '12H'),
(3, 630, 'Erika Anggraini', '12H'),
(3, 631, 'Farhan Anggraini', '12H'),
(3, 632, 'Gita Anggraini', '12H'),
(3, 633, 'Hendra Anggraini', '12H'),
(3, 634, 'Intan Anggraini', '12H'),
(3, 635, 'Jihan Anggraini', '12H'),
(3, 636, 'Kevin Anggraini', '12H'),
(3, 637, 'Laila Anggraini', '12H'),
(3, 638, 'Miko Anggraini', '12H'),
(3, 639, 'Nadia Anggraini', '12H'),
(3, 640, 'Oki Anggraini', '12H'),
(3, 641, 'Andi Wulandari', '12I'),
(3, 642, 'Budi Wulandari', '12I'),
(3, 643, 'Citra Wulandari', '12I'),
(3, 644, 'Dewi Wulandari', '12I'),
(3, 645, 'Eko Wulandari', '12I'),
(3, 646, 'Fitri Wulandari', '12I'),
(3, 647, 'Gilang Wulandari', '12I'),
(3, 648, 'Hana Wulandari', '12I'),
(3, 649, 'Indra Wulandari', '12I'),
(3, 650, 'Joko Wulandari', '12I'),
(3, 651, 'Kiki Wulandari', '12I'),
(3, 652, 'Lestari Wulandari', '12I'),
(3, 653, 'Maya Wulandari', '12I'),
(3, 654, 'Naufal Wulandari', '12I'),
(3, 655, 'Olivia Wulandari', '12I'),
(3, 656, 'Putra Wulandari', '12I'),
(3, 657, 'Qori Wulandari', '12I'),
(3, 658, 'Rizky Wulandari', '12I'),
(3, 659, 'Siti Wulandari', '12I'),
(3, 660, 'Tegar Wulandari', '12I'),
(3, 661, 'Umar Wulandari', '12J'),
(3, 662, 'Vina Wulandari', '12J'),
(3, 663, 'Wahyu Wulandari', '12J'),
(3, 664, 'Yusuf Wulandari', '12J'),
(3, 665, 'Zahra Wulandari', '12J'),
(3, 666, 'Agus Wulandari', '12J'),
(3, 667, 'Bayu Wulandari', '12J'),
(3, 668, 'Cahya Wulandari', '12J'),
(3, 669, 'Dimas Wulandari', '12J'),
(3, 670, 'Erika Wulandari', '12J'),
(3, 671, 'Farhan Wulandari', '12J'),
(3, 672, 'Gita Wulandari', '12J'),
(3, 673, 'Hendra Wulandari', '12J'),
(3, 674, 'Intan Wulandari', '12J'),
(3, 675, 'Jihan Wulandari', '12J'),
(3, 676, 'Kevin Wulandari', '12J'),
(3, 677, 'Laila Wulandari', '12J'),
(3, 678, 'Miko Wulandari', '12J'),
(3, 679, 'Nadia Wulandari', '12J'),
(3, 680, 'Oki Wulandari', '12J'),
(3, 681, 'Andi Puspita', '12K'),
(3, 682, 'Budi Puspita', '12K'),
(3, 683, 'Citra Puspita', '12K'),
(3, 684, 'Dewi Puspita', '12K'),
(3, 685, 'Eko Puspita', '12K'),
(3, 686, 'Fitri Puspita', '12K'),
(3, 687, 'Gilang Puspita', '12K'),
(3, 688, 'Hana Puspita', '12K'),
(3, 689, 'Indra Puspita', '12K'),
(3, 690, 'Joko Puspita', '12K'),
(3, 691, 'Kiki Puspita', '12K'),
(3, 692, 'Lestari Puspita', '12K'),
(3, 693, 'Maya Puspita', '12K'),
(3, 694, 'Naufal Puspita', '12K'),
(3, 695, 'Olivia Puspita', '12K'),
(3, 696, 'Putra Puspita', '12K'),
(3, 697, 'Qori Puspita', '12K'),
(3, 698, 'Rizky Puspita', '12K'),
(3, 699, 'Siti Puspita', '12K'),
(3, 700, 'Tegar Puspita', '12K'),
(3, 701, 'Umar Puspita', '12L'),
(3, 702, 'Vina Puspita', '12L'),
(3, 703, 'Wahyu Puspita', '12L'),
(3, 704, 'Yusuf Puspita', '12L'),
(3, 705, 'Zahra Puspita', '12L'),
(3, 706, 'Agus Puspita', '12L'),
(3, 707, 'Bayu Puspita', '12L'),
(3, 708, 'Cahya Puspita', '12L'),
(3, 709, 'Dimas Puspita', '12L'),
(3, 710, 'Erika Puspita', '12L'),
(3, 711, 'Farhan Puspita', '12L'),
(3, 712, 'Gita Puspita', '12L'),
(3, 713, 'Hendra Puspita', '12L'),
(3, 714, 'Intan Puspita', '12L'),
(3, 715, 'Jihan Puspita', '12L'),
(3, 716, 'Kevin Puspita', '12L'),
(3, 717, 'Laila Puspita', '12L'),
(3, 718, 'Miko Puspita', '12L'),
(3, 719, 'Nadia Puspita', '12L'),
(3, 720, 'Oki Puspita', '12L');

-- --------------------------------------------------------

--
-- View `v_siswa_detail` (BARU, menggantikan v_siswa_sd/smp/sma)
-- Menyertakan `id_sekolah` agar bisa join balik ke tabel siswa.
-- Tidak memakai row_number(), jadi ID stabil.
--

DROP VIEW IF EXISTS `v_siswa_sd`;
DROP VIEW IF EXISTS `v_siswa_smp`;
DROP VIEW IF EXISTS `v_siswa_sma`;
DROP VIEW IF EXISTS `v_siswa_detail`;

CREATE VIEW `v_siswa_detail` AS
SELECT
  sw.`id_sekolah`   AS `id_sekolah`,
  sw.`id_siswa`     AS `id_siswa`,
  sw.`nama_siswa`   AS `nama_siswa`,
  sw.`kelas`        AS `kelas`,
  sk.`nama_sekolah` AS `nama_sekolah`,
  sk.`jenjang`      AS `jenjang`
FROM `siswa` sw
JOIN `sekolah` sk ON sk.`id_sekolah` = sw.`id_sekolah`;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `alergi_siswa`
--
ALTER TABLE `alergi_siswa`
  ADD PRIMARY KEY (`id_sekolah`,`id_siswa`,`id_bahan`),
  ADD KEY `id_bahan` (`id_bahan`);

--
-- Indeks untuk tabel `bahan_baku`
--
ALTER TABLE `bahan_baku`
  ADD PRIMARY KEY (`id_bahan`),
  ADD UNIQUE KEY `nama_bahan` (`nama_bahan`);

--
-- Indeks untuk tabel `dapur_umum`
--
ALTER TABLE `dapur_umum`
  ADD PRIMARY KEY (`id_dapur`);

--
-- Indeks untuk tabel `detail_menu_bahan`
--
ALTER TABLE `detail_menu_bahan`
  ADD PRIMARY KEY (`id_menu`,`id_bahan`),
  ADD KEY `id_bahan` (`id_bahan`);

--
-- Indeks untuk tabel `paket_menu`
--
ALTER TABLE `paket_menu`
  ADD PRIMARY KEY (`id_menu`);

--
-- Indeks untuk tabel `pengiriman_harian`
--
ALTER TABLE `pengiriman_harian`
  ADD PRIMARY KEY (`id_pengiriman`),
  ADD KEY `id_dapur` (`id_dapur`),
  ADD KEY `id_sekolah` (`id_sekolah`),
  ADD KEY `id_menu` (`id_menu`);

--
-- Indeks untuk tabel `sekolah`
--
ALTER TABLE `sekolah`
  ADD PRIMARY KEY (`id_sekolah`);

--
-- Indeks untuk tabel `siswa`
--
ALTER TABLE `siswa`
  ADD PRIMARY KEY (`id_sekolah`,`id_siswa`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `bahan_baku`
--
ALTER TABLE `bahan_baku`
  MODIFY `id_bahan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `stok_transaksi`
--
ALTER TABLE `stok_transaksi`
  MODIFY `id_transaksi` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `dapur_umum`
--
ALTER TABLE `dapur_umum`
  MODIFY `id_dapur` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `paket_menu`
--
ALTER TABLE `paket_menu`
  MODIFY `id_menu` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `pengiriman_harian`
--
ALTER TABLE `pengiriman_harian`
  MODIFY `id_pengiriman` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT untuk tabel `sekolah`
--
ALTER TABLE `sekolah`
  MODIFY `id_sekolah` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `alergi_siswa`
--
ALTER TABLE `alergi_siswa`
  ADD CONSTRAINT `alergi_siswa_ibfk_1` FOREIGN KEY (`id_sekolah`,`id_siswa`) REFERENCES `siswa` (`id_sekolah`, `id_siswa`),
  ADD CONSTRAINT `alergi_siswa_ibfk_2` FOREIGN KEY (`id_bahan`) REFERENCES `bahan_baku` (`id_bahan`);

--
-- Ketidakleluasaan untuk tabel `stok_transaksi`
--
ALTER TABLE `stok_transaksi`
  ADD CONSTRAINT `stok_transaksi_ibfk_1` FOREIGN KEY (`id_bahan`) REFERENCES `bahan_baku` (`id_bahan`);

--
-- Ketidakleluasaan untuk tabel `detail_menu_bahan`
--
ALTER TABLE `detail_menu_bahan`
  ADD CONSTRAINT `detail_menu_bahan_ibfk_1` FOREIGN KEY (`id_menu`) REFERENCES `paket_menu` (`id_menu`),
  ADD CONSTRAINT `detail_menu_bahan_ibfk_2` FOREIGN KEY (`id_bahan`) REFERENCES `bahan_baku` (`id_bahan`);

--
-- Ketidakleluasaan untuk tabel `pengiriman_harian`
--
ALTER TABLE `pengiriman_harian`
  ADD CONSTRAINT `pengiriman_harian_ibfk_1` FOREIGN KEY (`id_dapur`) REFERENCES `dapur_umum` (`id_dapur`),
  ADD CONSTRAINT `pengiriman_harian_ibfk_2` FOREIGN KEY (`id_sekolah`) REFERENCES `sekolah` (`id_sekolah`),
  ADD CONSTRAINT `pengiriman_harian_ibfk_3` FOREIGN KEY (`id_menu`) REFERENCES `paket_menu` (`id_menu`);

--
-- Ketidakleluasaan untuk tabel `siswa`
--
ALTER TABLE `siswa`
  ADD CONSTRAINT `siswa_ibfk_1` FOREIGN KEY (`id_sekolah`) REFERENCES `sekolah` (`id_sekolah`);

-- --------------------------------------------------------

--
-- Trigger sinkronisasi stok (BARU di v2)
-- Dibuat SETELAH opening_balance di-insert agar stok tidak dobel.
--

DELIMITER $$

CREATE TRIGGER `trg_stok_transaksi_after_insert`
AFTER INSERT ON `stok_transaksi`
FOR EACH ROW
BEGIN
  IF NEW.`tipe` = 'masuk' THEN
    UPDATE `bahan_baku` SET `stok` = `stok` + NEW.`jumlah` WHERE `id_bahan` = NEW.`id_bahan`;
  ELSEIF NEW.`tipe` = 'keluar' THEN
    UPDATE `bahan_baku` SET `stok` = `stok` - NEW.`jumlah` WHERE `id_bahan` = NEW.`id_bahan`;
  ELSEIF NEW.`tipe` = 'koreksi' THEN
    UPDATE `bahan_baku` SET `stok` = NEW.`jumlah` WHERE `id_bahan` = NEW.`id_bahan`;
  END IF;
END$$

CREATE TRIGGER `trg_stok_transaksi_after_delete`
AFTER DELETE ON `stok_transaksi`
FOR EACH ROW
BEGIN
  IF OLD.`tipe` = 'masuk' THEN
    UPDATE `bahan_baku` SET `stok` = `stok` - OLD.`jumlah` WHERE `id_bahan` = OLD.`id_bahan`;
  ELSEIF OLD.`tipe` = 'keluar' THEN
    UPDATE `bahan_baku` SET `stok` = `stok` + OLD.`jumlah` WHERE `id_bahan` = OLD.`id_bahan`;
  END IF;
END$$

DELIMITER ;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
