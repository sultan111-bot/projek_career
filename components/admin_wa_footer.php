<?php
// components/admin_wa_footer.php
// Render baris footer "Kontak Admin (WhatsApp)" di bawah tabel Detail Kegiatan.
// Wajib: includes/wa_helper.php sudah di-include di halaman pemanggil.

if (!function_exists('cc_render_admin_wa_footer')) {
  function cc_render_admin_wa_footer(int $colspan = 4, ?string $adminWaOverride = null, string $prefill = ''): void {
    // Ambil identitas peserta jika tersedia di global variabel halaman
    $nama = $GLOBALS['user']['name'] ?? $GLOBALS['u']['name'] ?? $GLOBALS['mhs']['nama'] ?? '';
    $npm  = $GLOBALS['user']['npm']  ?? $GLOBALS['u']['npm']  ?? $GLOBALS['mhs']['npm']  ?? '';

    $adminWa = $adminWaOverride ?? ($GLOBALS['event']['admin_wa'] ?? $GLOBALS['row']['admin_wa_global'] ?? ADMIN_WHATSAPP);
    if ($prefill === '') {
      $prefill = "Halo Admin, saya $nama (NPM $npm). Ingin konfirmasi pelatihan yang saya ikuti.";
    }

    echo "<tfoot>\n<tr>\n";
    echo "<td colspan=\"" . (int)$colspan . "\" class=\"text-end fw-semibold\">Kontak Admin (WhatsApp):</td>\n";
    echo "<td>";
    if ($adminWa) echo cc_wa_link($adminWa, $adminWa, $prefill); else echo '<span class=\"text-muted\">-</span>';
    echo "</td>\n</tr>\n</tfoot>\n";
  }
}