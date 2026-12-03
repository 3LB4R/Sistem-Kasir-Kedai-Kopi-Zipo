<?php
require_once 'model.php';
require_once 'Database.php';
/**
 * File: Service.php
 * Project: Sistem Kasir Kedai Kopi Zipo
 * Tanggung Jawab: Thoriq Albar Romanov
 * Deskripsi: Pure Native OOP PHP tanpa framework dengan penerapan prinsip SOLID.
 *
 * Integrasi File Kelompok:
 * - Model.php    (Muhammad Khatir Ma'arif) : Class Menu (parent), Kopi, Snack
 * - Database.php (Zahra Salsabila Zaky)    : Class FirebaseStorage implements PenyimpananTransaksi
 * - index.php    (Putri Septriasa)         : Form HTML & alur input kasir
 */

// ============================================================================
// 1. INTERFACE PENYIMPANAN TRANSAKSI (ISP & DIP)
// Kontrak khusus penyimpanan data agar class Kasir tidak bergantung langsung
// pada detail teknis Firebase (cURL / REST API).
// ============================================================================
// interface PenyimpananTransaksi
// {
//     public function simpan(array $dataTransaksi): bool;
// }

// ============================================================================
// 2. INTERFACE METODE PEMBAYARAN (OCP, ISP, DIP)
// Terbuka untuk penambahan metode pembayaran baru (OCP), tertutup dari
// perubahan kode di dalam class Kasir.
// ============================================================================
interface MetodePembayaran
{
    public function getNamaMetode(): string;

    public function hitungTotal(float $subtotal): float;

    public function bayar(float $totalTagihan, float $jumlahBayar): array;
}

// ============================================================================
// 3. IMPLEMENTASI METODE PEMBAYARAN (SRP & LSP)
// Setiap class memiliki satu tanggung jawab (SRP) dan dapat saling
// menggantikan tanpa merusak logika Kasir (LSP).
// ============================================================================

/**
 * Pembayaran Tunai (Cash)
 */
class PembayaranTunai implements MetodePembayaran
{
    public function getNamaMetode(): string
    {
        return 'Tunai';
    }

    public function hitungTotal(float $subtotal): float
    {
        return $subtotal;
    }

    public function bayar(float $totalTagihan, float $jumlahBayar): array
    {
        if ($jumlahBayar < $totalTagihan) {
            $kurang = $totalTagihan - $jumlahBayar;
            throw new Exception(
                'Uang tunai kurang Rp ' . number_format($kurang, 0, ',', '.')
            );
        }

        $kembalian = $jumlahBayar - $totalTagihan;

        return [
            'status'       => 'LUNAS',
            'total_bayar'  => $totalTagihan,
            'uang_dibayar' => $jumlahBayar,
            'kembalian'    => $kembalian
        ];
    }
}

/**
 * Pembayaran Non-Tunai via QRIS
 */
class PembayaranQRIS implements MetodePembayaran
{
    private float $biayaAdmin;

    public function __construct(float $biayaAdmin = 0)
    {
        $this->biayaAdmin = $biayaAdmin;
    }

    public function getNamaMetode(): string
    {
        return 'QRIS';
    }

    public function hitungTotal(float $subtotal): float
    {
        return $subtotal + $this->biayaAdmin;
    }

    public function bayar(float $totalTagihan, float $jumlahBayar): array
    {
        // Pembayaran non-tunai otomatis pas sesuai total tagihan
        return [
            'status'       => 'LUNAS',
            'total_bayar'  => $totalTagihan,
            'uang_dibayar' => $totalTagihan,
            'kembalian'    => 0
        ];
    }
}

/**
 * Pembayaran Non-Tunai via Transfer Bank / E-Wallet
 */
class PembayaranTransfer implements MetodePembayaran
{
    private string $namaBank;

    public function __construct(string $namaBank = 'Transfer Bank')
    {
        $this->namaBank = $namaBank;
    }

    public function getNamaMetode(): string
    {
        return $this->namaBank;
    }

    public function hitungTotal(float $subtotal): float
    {
        return $subtotal;
    }

    public function bayar(float $totalTagihan, float $jumlahBayar): array
    {
        return [
            'status'       => 'LUNAS',
            'total_bayar'  => $totalTagihan,
            'uang_dibayar' => $totalTagihan,
            'kembalian'    => 0
        ];
    }
}

// ============================================================================
// 4. SERVICE KASIR (SRP & DIP)
// Mengelola keranjang pesanan, menghitung tagihan, memproses pembayaran,
// dan menyimpan transaksi melalui interface PenyimpananTransaksi.
// ============================================================================
class Kasir
{
    private PenyimpananTransaksi $penyimpanan;
    private MetodePembayaran $metodePembayaran;
    private array $keranjang = [];

    /**
     * Dependency Injection melalui constructor (DIP)
     */
    public function __construct(PenyimpananTransaksi $penyimpanan, MetodePembayaran $metodePembayaran)
    {
        $this->penyimpanan = $penyimpanan;
        $this->metodePembayaran = $metodePembayaran;
    }

    /**
     * Mengganti metode pembayaran saat runtime tanpa mengubah isi class Kasir (OCP)
     */
    public function setMetodePembayaran(MetodePembayaran $metodePembayaran): void
    {
        $this->metodePembayaran = $metodePembayaran;
    }

    /**
     * Menambahkan objek Menu (Kopi / Snack dari Model.php) ke keranjang pesanan
     */
    public function tambahPesanan(Menu $item, int $jumlah = 1): void
    {
        if ($jumlah <= 0) {
            throw new Exception('Jumlah pesanan minimal 1 item.');
        }

        public function tambahPesanan(Menu $item, int $jumlah = 1): void
{
    if ($jumlah <= 0) {
        throw new Exception('Jumlah pesanan minimal 1 item.');
    }

    // Menghitung subtotal sesuai varian menu
    $subtotal = $item->hitungSubtotal($jumlah);

    // Menghitung harga satuan setelah tambahan varian
    $hargaSatuan = intdiv($subtotal, $jumlah);

    $this->keranjang[] = [
        'nama_menu'    => $item->getNama(),
        'kategori'     => get_class($item),
        'varian'       => $item->getInfoVarian(),
        'harga_satuan' => $hargaSatuan,
        'jumlah'       => $jumlah,
        'subtotal'     => $subtotal
    ];
}
    }

    /**
     * Mengambil daftar item di keranjang
     */
    public function getKeranjang(): array
    {
        return $this->keranjang;
    }

    /**
     * Menghitung subtotal seluruh item di keranjang
     */
    public function hitungSubtotal(): float
    {
        $subtotal = 0;
        foreach ($this->keranjang as $item) {
            $subtotal += $item['subtotal'];
        }
        return $subtotal;
    }

    /**
     * Menghitung total akhir sesuai aturan metode pembayaran yang dipilih
     */
    public function hitungTotalBayar(): float
    {
        $subtotal = $this->hitungSubtotal();
        return $this->metodePembayaran->hitungTotal($subtotal);
    }

    /**
     * Memproses transaksi kasir dan menyimpannya ke PenyimpananTransaksi (Firebase)
     */
    public function prosesTransaksi(string $namaPelanggan, float $jumlahBayar = 0): array
    {
        if (empty($this->keranjang)) {
            throw new Exception('Keranjang pesanan masih kosong.');
        }

        $namaPelanggan = trim($namaPelanggan);
        if ($namaPelanggan === '') {
            $namaPelanggan = 'Pelanggan Umum';
        }

        $subtotal     = $this->hitungSubtotal();
        $totalTagihan = $this->hitungTotalBayar();

        // 1. Proses pembayaran lewat kontrak MetodePembayaran
        $hasilBayar = $this->metodePembayaran->bayar($totalTagihan, $jumlahBayar);

        // 2. Siapkan array data transaksi untuk disimpan
        date_default_timezone_set('Asia/Makassar');
        $dataTransaksi = [
            'id_transaksi'      => 'TRX-' . date('YmdHis') . '-' . rand(100, 999),
            'tanggal'           => date('Y-m-d H:i:s'),
            'nama_pelanggan'    => $namaPelanggan,
            'pesanan'           => $this->keranjang,
            'subtotal'          => $subtotal,
            'total_bayar'       => $hasilBayar['total_bayar'],
            'metode_pembayaran' => $this->metodePembayaran->getNamaMetode(),
            'uang_dibayar'      => $hasilBayar['uang_dibayar'],
            'kembalian'         => $hasilBayar['kembalian'],
            'status'            => $hasilBayar['status']
        ];

        // 3. Simpan transaksi lewat kontrak PenyimpananTransaksi (FirebaseStorage)
        $berhasilSimpan = $this->penyimpanan->simpan($dataTransaksi);

        if (!$berhasilSimpan) {
            throw new Exception('Gagal menyimpan data transaksi ke database.');
        }

        // 4. Reset keranjang setelah transaksi berhasil
        $this->keranjang = [];

        return $dataTransaksi;
    }
}
