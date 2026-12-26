//
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-dashboard-theme-toggle]').forEach((button) => {
        const updateButton = () => {
            const isDark = document.documentElement.dataset.dashboardTheme === 'dark';
            button.setAttribute('aria-pressed', String(isDark));
            button.setAttribute('aria-label', isDark ? 'Aktifkan mode siang' : 'Aktifkan mode malam');
            button.querySelector('[data-theme-label]').textContent = isDark ? 'Mode siang' : 'Mode malam';
            button.querySelector('[data-theme-sun]').classList.toggle('hidden', isDark);
            button.querySelector('[data-theme-moon]').classList.toggle('hidden', !isDark);
        };

        button.addEventListener('click', () => {
            const theme = document.documentElement.dataset.dashboardTheme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.dashboardTheme = theme;
            try {
                localStorage.setItem('koni-dashboard-theme', theme);
            } catch (error) {
                console.warn('Preferensi tema tidak dapat disimpan.', error);
            }
            updateButton();
        });

        updateButton();
    });

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);

        if (!input) {
            return;
        }

        button.addEventListener('click', () => {
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.setAttribute('aria-label', showPassword ? 'Sembunyikan password' : 'Tampilkan password');
            button.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
            button.querySelector('[data-password-icon]').textContent = showPassword ? 'Sembunyikan' : 'Tampilkan';
        });
    });

    document.querySelectorAll('[data-create-folder]').forEach((form) => {
        const folderSelect = form.querySelector('[data-folder-select]');
        const newFolder = form.querySelector('[data-new-folder]');

        if (!folderSelect || !newFolder) {
            return;
        }

        const syncNewFolder = () => {
            const isNewFolder = folderSelect.value === '__new';
            newFolder.classList.toggle('hidden', !isNewFolder);
            newFolder.querySelector('input')?.toggleAttribute('required', isNewFolder);
        };

        folderSelect.addEventListener('change', syncNewFolder);
        syncNewFolder();
    });

    document.querySelectorAll('[data-auto-filter]').forEach((form) => {
        let timeout;
        const searchField = form.querySelector('[data-auto-filter-search]');

        if (searchField) {
            searchField.addEventListener('input', () => {
                window.clearTimeout(timeout);
                timeout = window.setTimeout(() => form.requestSubmit(), 300);
            });
        }

        form.querySelectorAll('[data-auto-filter-select]').forEach((field) => {
            field.addEventListener('change', () => form.requestSubmit());
        });
    });

    const letterTemplates = {
            lpj: '<p>Nomor: [Nomor surat]</p><p>Perihal: Laporan Pertanggungjawaban</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Bersama surat ini kami sampaikan laporan pertanggungjawaban kegiatan [nama kegiatan] yang telah dilaksanakan pada [tanggal] di [lokasi].</p><p>&nbsp;</p><p><strong>I. Pendahuluan</strong></p><p>[Latar belakang dan tujuan kegiatan]</p><p><strong>II. Pelaksanaan Kegiatan</strong></p><p>[Waktu, tempat, peserta, dan rangkaian kegiatan]</p><p><strong>III. Realisasi Anggaran</strong></p><p>[Ringkasan pemasukan dan pengeluaran; lampirkan rincian bila diperlukan]</p><p><strong>IV. Penutup</strong></p><p>[Kesimpulan dan ucapan terima kasih]</p><p>&nbsp;</p><p>Demikian laporan ini kami sampaikan. Atas perhatian dan kerja sama yang diberikan, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
            proposal_permohonan: '<p>Nomor: [Nomor surat]</p><p>Perihal: Permohonan [tujuan permohonan]</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Dalam rangka [latar belakang/kegiatan], kami dari [nama unit/cabang] bermaksud mengajukan permohonan [dukungan/bantuan] untuk [tujuan].</p><p>&nbsp;</p><p>Adapun rencana kegiatan/permohonan kami adalah sebagai berikut:</p><ul><li>Nama kegiatan/keperluan: [isi]</li><li>Waktu dan tempat: [isi]</li><li>Bentuk dukungan yang dimohonkan: [isi]</li></ul><p>Rincian proposal dan dokumen pendukung dapat disertakan pada bagian lampiran.</p><p>&nbsp;</p><p>Demikian permohonan ini kami sampaikan. Atas perhatian dan dukungan Bapak/Ibu, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
            peminjaman: '<p>Nomor: [Nomor surat]</p><p>Perihal: Permohonan Peminjaman [barang/tempat]</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Sehubungan dengan pelaksanaan [nama kegiatan] oleh [nama unit/cabang], kami bermaksud memohon peminjaman:</p><ul><li>Barang/tempat: [isi]</li><li>Jumlah/kapasitas: [isi]</li><li>Waktu penggunaan: [tanggal dan jam]</li><li>Tujuan penggunaan: [isi]</li></ul><p>Kami akan menjaga dan mengembalikan barang/tempat tersebut sesuai ketentuan yang berlaku.</p><p>&nbsp;</p><p>Demikian permohonan ini kami sampaikan. Atas izin dan kerja samanya, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
            pemberitahuan: '<p>Nomor: [Nomor surat]</p><p>Perihal: Pemberitahuan [hal yang diberitahukan]</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Melalui surat ini kami memberitahukan bahwa [isi pemberitahuan].</p><p>&nbsp;</p><p>Pelaksanaan/keterangan:</p><ul><li>Hari/tanggal: [isi]</li><li>Waktu: [isi]</li><li>Tempat: [isi]</li><li>Keterangan tambahan: [isi]</li></ul><p>Demikian pemberitahuan ini kami sampaikan agar dapat diketahui dan ditindaklanjuti sebagaimana mestinya. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
            permohonan_izin: '<p>Nomor: [Nomor surat]</p><p>Perihal: Permohonan Izin [keperluan]</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Sehubungan dengan [alasan/keperluan], kami memohon izin untuk [kegiatan/keperluan] yang akan dilaksanakan pada:</p><ul><li>Hari/tanggal: [isi]</li><li>Waktu: [isi]</li><li>Tempat: [isi]</li><li>Peserta/pihak terkait: [isi]</li></ul><p>Kami bersedia mematuhi ketentuan dan menjaga ketertiban selama kegiatan berlangsung.</p><p>&nbsp;</p><p>Demikian permohonan izin ini kami sampaikan. Atas izin dan perhatian Bapak/Ibu, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
            balasan: '<p>Nomor: [Nomor surat balasan]</p><p>Perihal: Balasan atas [perihal surat asal]</p><p>&nbsp;</p><p>Kepada Yth.</p><p>[Nama/Jabatan Penerima]</p><p>di tempat</p><p>&nbsp;</p><p>Dengan hormat,</p><p>Menindaklanjuti surat [nomor surat asal] tanggal [tanggal surat asal] perihal [perihal surat asal], bersama ini kami sampaikan bahwa [isi jawaban/tanggapan].</p><p>&nbsp;</p><p>[Penjelasan atau tindak lanjut]</p><p>&nbsp;</p><p>Demikian balasan ini kami sampaikan. Atas perhatian dan kerja samanya, kami ucapkan terima kasih.</p><p>&nbsp;</p><p>Hormat kami,</p><p>[Nama dan jabatan]</p>',
    };

    document.querySelectorAll('[data-letter-editor]').forEach((container) => {
            const editor = container.querySelector('[data-letter-editor-content]');
            const input = container.querySelector('[data-letter-editor-input]');
            const templatePicker = container.querySelector('[data-template-picker]');
            const typePicker = document.querySelector('[data-letter-type]');
            const form = container.closest('form');

            if (!editor || !input || !templatePicker || !form) {
                return;
            }

            const applyTemplate = (type) => {
                const template = letterTemplates[type];
                if (!template) {
                    return;
                }

                if (editor.innerText.trim() !== '' && !window.confirm('Ganti seluruh isi surat dengan template yang dipilih?')) {
                    return;
                }

                editor.innerHTML = template;
                input.value = template;
            };

            if (editor.innerText.trim() === '') {
                const initialType = typePicker?.value || (form.querySelector('input[name="jenis_surat"]')?.value ?? '');
                if (letterTemplates[initialType]) {
                    editor.innerHTML = letterTemplates[initialType];
                    input.value = editor.innerHTML;
                }
            }

            templatePicker.addEventListener('change', () => {
                applyTemplate(templatePicker.value);
            });

            typePicker?.addEventListener('change', () => {
                if (letterTemplates[typePicker.value]) {
                    templatePicker.value = typePicker.value;
                    applyTemplate(typePicker.value);
                }
            });

            container.querySelectorAll('[data-editor-command]').forEach((button) => {
                button.addEventListener('click', () => {
                    editor.focus();
                    document.execCommand(button.dataset.editorCommand);
                    input.value = editor.innerHTML;
                });
            });

            const blockPicker = container.querySelector('[data-editor-block]');
            blockPicker?.addEventListener('change', () => {
                editor.focus();
                document.execCommand('formatBlock', false, blockPicker.value);
                input.value = editor.innerHTML;
            });

            editor.addEventListener('input', () => {
                input.value = editor.innerHTML;
            });

            form.addEventListener('submit', () => {
                input.value = editor.innerHTML;
        });
    });
});
