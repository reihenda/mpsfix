{{-- Konfirmasi tombol ubah status customer (.form-status-customer). Dipakai di Pencatatan Data Customer & Kelola User. --}}
<script>
    $(document).on('submit', '.form-status-customer', function (e) {
        var f = this, aktifkan = $(f).find('input[name="is_active"]').val() === '1';
        e.preventDefault();
        Swal.fire({
            title: aktifkan ? 'Aktifkan kembali?' : 'Nonaktifkan customer?',
            html: '<strong>' + $('<div>').text($(f).data('nama')).html() + '</strong><br>' + (aktifkan
                ? 'Customer akan tampil lagi di daftar.'
                : 'Customer disembunyikan dari daftar dan peringatan saldo. Semua datanya tetap tersimpan dan bisa diaktifkan kembali.'),
            icon: aktifkan ? 'question' : 'warning',
            showCancelButton: true,
            confirmButtonText: aktifkan ? 'Ya, aktifkan' : 'Ya, nonaktifkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: aktifkan ? '#28a745' : '#6c757d',
        }).then(function (r) { if (r.isConfirmed) f.submit(); });
    });
</script>
