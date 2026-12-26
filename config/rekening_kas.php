<?php

if (!function_exists('ambil_rekening_kas')) {
    function ambil_rekening_kas(array $profilWarga): array
    {
        $config = [
            'default' => [
                'bank' => 'BCA',
                'nomor' => '1234-5678-90',
                'atas_nama' => 'Bendahara',
            ],
            'rw' => [
                // 1 => ['bank' => 'Mandiri RW 01', 'nomor' => '1300-0011-2233', 'atas_nama' => 'Bendahara RW 01'],
            ],
            'rt' => [
                // 1 => ['bank' => 'BCA', 'nomor' => '1234-5678-90', 'atas_nama' => 'Bendahara RT 01'],
            ],
        ];

        $idRt = isset($profilWarga['id_rt']) ? (int) $profilWarga['id_rt'] : 0;
        $idRw = isset($profilWarga['id_rw']) ? (int) $profilWarga['id_rw'] : 0;

        if ($idRt > 0 && isset($config['rt'][$idRt])) {
            return array_merge($config['default'], $config['rt'][$idRt]);
        }

        if ($idRw > 0 && isset($config['rw'][$idRw])) {
            return array_merge($config['default'], $config['rw'][$idRw]);
        }

        $fallback = $config['default'];
        if (!empty($profilWarga['bendahara_rt'])) {
            $fallback['atas_nama'] = (string) $profilWarga['bendahara_rt'];
        }

        return $fallback;
    }
}