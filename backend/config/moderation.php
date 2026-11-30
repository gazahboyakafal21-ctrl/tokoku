<?php

return [
    'suspension_reasons' => [
        'users' => [
            'fraud_payment' => 'Dugaan penipuan atau penyalahgunaan proses pembayaran.',
            'harassment' => 'Pelecehan, ancaman, atau komunikasi yang tidak pantas.',
            'false_identity' => 'Informasi identitas atau kontak tidak valid atau menyesatkan.',
            'transaction_abuse' => 'Manipulasi pesanan, ulasan, promosi, atau transaksi.',
            'chargeback_abuse' => 'Penyalahgunaan pembatalan, sengketa, atau pengembalian dana.',
            'repeated_policy_violation' => 'Pelanggaran kebijakan SiTOKO - Serba Ada yang berulang.',
            'other' => 'Pelanggaran lain terhadap ketentuan SiTOKO - Serba Ada.',
        ],
        'shops' => [
            'prohibited_listing' => 'Memasarkan produk atau layanan yang dilarang.',
            'misleading_listing' => 'Informasi produk, layanan, harga, atau foto menyesatkan.',
            'counterfeit_goods' => 'Dugaan produk palsu atau pelanggaran hak kekayaan intelektual.',
            'transaction_manipulation' => 'Manipulasi transaksi, ulasan, atau aktivitas platform.',
            'order_fulfillment' => 'Pesanan berulang kali dibatalkan atau tidak dipenuhi dengan baik.',
            'customer_reports' => 'Laporan pelanggan berulang yang belum ditindaklanjuti.',
            'identity_mismatch' => 'Informasi identitas, alamat, atau pencairan tidak akurat.',
            'other' => 'Pelanggaran lain terhadap ketentuan SiTOKO - Serba Ada.',
        ],
    ],
];
