<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\Atlet;
use App\Models\CabangOlahraga;
use App\Models\Pelatih;
use App\Models\Pengurus;
use App\Models\ProfilKoni;
use App\Models\Publikasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_displays_configured_social_media_links(): void
    {
        ProfilKoni::current()->update([
            'instagram' => 'https://instagram.com/example',
            'whatsapp' => 'https://wa.me/620000000000',
            'tiktok' => 'https://tiktok.com/@example',
            'youtube' => 'https://youtube.com/@example',
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSeeInOrder([
                'aria-label="Media sosial KONI"',
                'href="https://instagram.com/example"',
                'href="https://wa.me/620000000000"',
                'href="https://tiktok.com/@example"',
                'href="https://youtube.com/@example"',
            ], false);
    }

    public function test_homepage_hides_unconfigured_social_media_links(): void
    {
        ProfilKoni::current()->update([
            'instagram' => 'https://instagram.com/example',
            'whatsapp' => null,
            'tiktok' => null,
            'youtube' => null,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('aria-label="Media sosial KONI"', false)
            ->assertSee('href="https://instagram.com/example"', false)
            ->assertDontSeeText('WhatsApp')
            ->assertDontSeeText('TikTok')
            ->assertDontSeeText('YouTube');
    }

    public function test_homepage_hides_social_media_section_when_no_links_are_configured(): void
    {
        ProfilKoni::current()->update([
            'instagram' => null,
            'whatsapp' => null,
            'tiktok' => null,
            'youtube' => null,
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertDontSee('aria-label="Media sosial KONI"', false);
    }

    public function test_homepage_is_public_and_shows_active_public_information(): void
    {
        $cabor = CabangOlahraga::create([
            'nama' => 'Bulutangkis',
            'singkatan' => 'PBSI',
            'deskripsi' => 'Pembinaan olahraga bulutangkis.',
            'status' => 'aktif',
        ]);

        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Publik',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        Pelatih::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pelatih Publik',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        Pengurus::create([
            'nama_lengkap' => 'Pengurus Kabupaten',
            'jabatan' => 'Ketua Umum',
            'status' => 'aktif',
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('KONI KLATEN')
            ->assertSee('Bulutangkis')
            ->assertSee('Pengurus Kabupaten')
            ->assertSee(route('public.atlet.index'), false)
            ->assertSee('Atlet aktif');
    }

    public function test_homepage_shows_clickable_news_agenda_and_management_photos(): void
    {
        $agenda = Agenda::create([
            'judul' => 'Kejuaraan Beranda',
            'slug' => 'kejuaraan-beranda',
            'jenis' => 'kejuaraan',
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'poster_path' => 'agenda/kejuaraan.jpg',
            'status' => Agenda::STATUS_PUBLISHED,
        ]);
        $publikasi = Publikasi::create([
            'judul' => 'Berita Kejuaraan Beranda',
            'slug' => 'berita-kejuaraan-beranda',
            'jenis' => Publikasi::JENIS_BERITA,
            'konten' => 'Berita kejuaraan KONI Klaten.',
            'media_path' => 'publikasi/berita-kejuaraan.jpg',
            'status' => Publikasi::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        Pengurus::create([
            'nama_lengkap' => 'Ketua Beranda',
            'jabatan' => 'Ketua Umum',
            'foto_path' => 'pengurus/ketua.jpg',
            'status' => 'aktif',
        ]);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('src="'.asset('storage/agenda/kejuaraan.jpg').'"', false)
            ->assertSee('mx-auto h-auto max-h-48 w-auto max-w-full', false)
            ->assertSee('href="'.route('public.agenda.show', $agenda->slug).'"', false)
            ->assertSee('src="'.route('public.publikasi.media', $publikasi->slug).'"', false)
            ->assertSee('href="'.route('public.berita.show', $publikasi->slug).'"', false)
            ->assertSee('href="'.asset('storage/pengurus/ketua.jpg').'" target="_blank" rel="noopener noreferrer"', false);

        $this->get(route('public.struktur.index'))
            ->assertOk()
            ->assertSee('h-44 overflow-hidden bg-slate-100', false)
            ->assertSee('href="'.asset('storage/pengurus/ketua.jpg').'" target="_blank" rel="noopener noreferrer"', false);
    }

    public function test_public_news_and_agenda_details_link_photos_to_full_size_images(): void
    {
        $agenda = Agenda::create([
            'judul' => 'Kejuaraan Detail',
            'slug' => 'kejuaraan-detail',
            'jenis' => 'kejuaraan',
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'poster_path' => 'agenda/kejuaraan-detail.jpg',
            'status' => Agenda::STATUS_PUBLISHED,
        ]);
        $publikasi = Publikasi::create([
            'judul' => 'Berita Kejuaraan Detail',
            'slug' => 'berita-kejuaraan-detail',
            'jenis' => Publikasi::JENIS_BERITA,
            'konten' => 'Berita kejuaraan KONI Klaten.',
            'media_path' => 'publikasi/berita-kejuaraan-detail.jpg',
            'status' => Publikasi::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        $this->get(route('public.agenda.show', $agenda->slug))
            ->assertOk()
            ->assertSee('mx-auto h-auto max-h-[420px] w-auto max-w-full', false)
            ->assertSee('href="'.asset('storage/agenda/kejuaraan-detail.jpg').'" target="_blank" rel="noopener noreferrer"', false);

        $this->get(route('public.berita.show', $publikasi->slug))
            ->assertOk()
            ->assertSee('mx-auto h-auto max-h-[420px] w-auto max-w-full', false)
            ->assertSee('href="'.route('public.publikasi.media', $publikasi->slug).'" target="_blank" rel="noopener noreferrer"', false);
    }

    public function test_public_cabor_search_ignores_array_query_values_safely(): void
    {
        CabangOlahraga::create([
            'nama' => 'Renang',
            'status' => 'aktif',
        ]);

        $this->get('/cabang-olahraga?q%5B%5D=renang')
            ->assertOk()
            ->assertSee('Renang');
    }

    public function test_public_athlete_directory_shows_only_public_fields_for_active_athletes_in_active_branches(): void
    {
        $cabor = CabangOlahraga::create(['nama' => 'Renang', 'status' => 'aktif']);
        $inactiveCabor = CabangOlahraga::create(['nama' => 'Cabor Tutup', 'status' => 'nonaktif']);

        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Dina <script>alert(1)</script>',
            'jenis_kelamin' => 'P',
            'nik' => '1234567890123456',
            'email' => 'dina-pribadi@example.test',
            'no_telepon' => '081234567890',
            'alamat' => 'Alamat Rahasia',
            'foto_path' => 'atlet/dina.jpg',
            'status' => 'aktif',
        ]);
        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Nonaktif',
            'jenis_kelamin' => 'L',
            'status' => 'nonaktif',
        ]);
        Atlet::create([
            'cabang_olahraga_id' => $inactiveCabor->id,
            'nama_lengkap' => 'Atlet Cabor Tutup',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $this->get('/atlet')
            ->assertOk()
            ->assertSee('Dina &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Renang')
            ->assertSee('storage/atlet/dina.jpg', false)
            ->assertDontSee('1234567890123456')
            ->assertDontSee('dina-pribadi@example.test')
            ->assertDontSee('081234567890')
            ->assertDontSee('Alamat Rahasia')
            ->assertDontSee('Atlet Nonaktif')
            ->assertDontSee('Atlet Cabor Tutup');
    }

    public function test_public_athlete_search_filters_names_and_keeps_search_in_pagination(): void
    {
        $cabor = CabangOlahraga::create(['nama' => 'Renang', 'status' => 'aktif']);
        foreach (range(1, 13) as $number) {
            Atlet::create([
                'cabang_olahraga_id' => $cabor->id,
                'nama_lengkap' => sprintf('Dina %02d', $number),
                'jenis_kelamin' => 'P',
                'status' => 'aktif',
            ]);
        }
        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Budi Pratama',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $this->get('/atlet?q=Dina')
            ->assertOk()
            ->assertSee('Dina 01')
            ->assertDontSee('Budi Pratama')
            ->assertSee('q=Dina&amp;page=2', false);

        $this->get('/atlet?q=Dina&page=2')
            ->assertOk()
            ->assertSee('Dina 13')
            ->assertDontSee('Budi Pratama');

        $this->get('/atlet?q=TidakAda')
            ->assertOk()
            ->assertSee('Atlet tidak ditemukan.')
            ->assertDontSee('Dina 01')
            ->assertDontSee('Budi Pratama');
    }

    public function test_public_athlete_search_handles_array_query_values(): void
    {
        $this->get('/atlet?q%5B%5D=nama')
            ->assertOk();
    }

    public function test_public_athlete_directory_also_searches_active_coaches_without_private_information(): void
    {
        $cabor = CabangOlahraga::create(['nama' => 'Renang', 'status' => 'aktif']);
        $inactiveCabor = CabangOlahraga::create(['nama' => 'Cabor Tutup', 'status' => 'nonaktif']);

        Pelatih::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pelatih Wulan',
            'jenis_kelamin' => 'P',
            'email' => 'privat-pelatih@example.test',
            'foto_path' => 'pelatih/wulan.jpg',
            'status' => 'aktif',
        ]);
        Pelatih::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pelatih Nonaktif',
            'jenis_kelamin' => 'L',
            'status' => 'nonaktif',
        ]);
        Pelatih::create([
            'cabang_olahraga_id' => $inactiveCabor->id,
            'nama_lengkap' => 'Pelatih Cabor Tutup',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        $this->get('/atlet?pelatih_q=Wulan')
            ->assertOk()
            ->assertSeeText('Pelatih Wulan')
            ->assertSeeText('Renang')
            ->assertSee('storage/pelatih/wulan.jpg', false)
            ->assertDontSee('privat-pelatih@example.test')
            ->assertDontSeeText('Pelatih Nonaktif')
            ->assertDontSeeText('Pelatih Cabor Tutup');
    }

    public function test_public_athlete_and_coach_searches_filter_independently(): void
    {
        $cabor = CabangOlahraga::create(['nama' => 'Renang', 'status' => 'aktif']);
        foreach (['Atlet Dina', 'Atlet Budi'] as $name) {
            Atlet::create([
                'cabang_olahraga_id' => $cabor->id,
                'nama_lengkap' => $name,
                'jenis_kelamin' => 'P',
                'status' => 'aktif',
            ]);
        }
        foreach (['Pelatih Wulan', 'Pelatih Rina'] as $name) {
            Pelatih::create([
                'cabang_olahraga_id' => $cabor->id,
                'nama_lengkap' => $name,
                'jenis_kelamin' => 'P',
                'status' => 'aktif',
            ]);
        }

        $this->get('/atlet?q=Dina')
            ->assertOk()
            ->assertSeeText('Atlet Dina')
            ->assertDontSeeText('Atlet Budi')
            ->assertSeeText('Pelatih Wulan')
            ->assertSeeText('Pelatih Rina');

        $this->get('/atlet?pelatih_q=Wulan')
            ->assertOk()
            ->assertSeeText('Atlet Dina')
            ->assertSeeText('Atlet Budi')
            ->assertSeeText('Pelatih Wulan')
            ->assertDontSeeText('Pelatih Rina');

        $this->get('/atlet?q=Dina&pelatih_q=Wulan')
            ->assertOk()
            ->assertSeeText('Atlet Dina')
            ->assertDontSeeText('Atlet Budi')
            ->assertSeeText('Pelatih Wulan')
            ->assertDontSeeText('Pelatih Rina')
            ->assertSee('name="q" value="Dina"', false)
            ->assertSee('name="pelatih_q" value="Wulan"', false);
    }

    public function test_public_coach_search_handles_array_query_values(): void
    {
        $this->get('/atlet?pelatih_q%5B%5D=nama')
            ->assertOk();
    }

    public function test_separate_searches_preserve_the_other_list_and_its_page(): void
    {
        $cabor = CabangOlahraga::create(['nama' => 'Renang', 'status' => 'aktif']);
        foreach (range(1, 13) as $number) {
            $attributes = [
                'cabang_olahraga_id' => $cabor->id,
                'jenis_kelamin' => 'P',
                'status' => 'aktif',
            ];
            Atlet::create($attributes + ['nama_lengkap' => sprintf('Atlet %02d', $number)]);
            Pelatih::create($attributes + ['nama_lengkap' => sprintf('Pelatih %02d', $number)]);
        }

        $this->get('/atlet?q=Atlet&pelatih_q=Pelatih&page=2&pelatih_page=2')
            ->assertOk()
            ->assertSeeText('Atlet 13')
            ->assertSeeText('Pelatih 13')
            ->assertSee('name="page" value="2"', false)
            ->assertSee('name="pelatih_page" value="2"', false)
            ->assertSee('pelatih_q=Pelatih&amp;pelatih_page=2#daftar-atlet', false)
            ->assertSee('q=Atlet&amp;page=2#daftar-pelatih', false);
    }

    public function test_public_cabor_directory_only_lists_active_branches(): void
    {
        CabangOlahraga::create([
            'nama' => 'Renang Aktif',
            'status' => 'aktif',
        ]);

        CabangOlahraga::create([
            'nama' => 'Cabor Nonaktif Rahasia',
            'status' => 'nonaktif',
        ]);

        $this->get(route('public.cabor.index'))
            ->assertOk()
            ->assertSee('Renang Aktif')
            ->assertDontSee('Cabor Nonaktif Rahasia');
    }

    public function test_public_cabor_detail_shows_active_people_but_not_private_contact_data(): void
    {
        $cabor = CabangOlahraga::create([
            'nama' => 'Atletik',
            'status' => 'aktif',
        ]);

        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Terpublikasi',
            'jenis_kelamin' => 'P',
            'email' => 'private-atlet@example.test',
            'no_telepon' => '081234567890',
            'status' => 'aktif',
        ]);

        Atlet::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Atlet Nonaktif Rahasia',
            'jenis_kelamin' => 'L',
            'status' => 'nonaktif',
        ]);

        Pelatih::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pelatih Terpublikasi',
            'jenis_kelamin' => 'L',
            'spesialisasi' => 'Lari jarak pendek',
            'status' => 'aktif',
        ]);

        Pengurus::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pengurus Atletik',
            'jabatan' => 'Ketua Cabor',
            'status' => 'aktif',
        ]);

        $this->get(route('public.cabor.show', $cabor))
            ->assertOk()
            ->assertSee('Atlet Terpublikasi')
            ->assertSee('Pelatih Terpublikasi')
            ->assertSee('Pengurus Atletik')
            ->assertDontSee('Atlet Nonaktif Rahasia')
            ->assertDontSee('private-atlet@example.test')
            ->assertDontSee('081234567890');
    }

    public function test_inactive_cabor_cannot_be_opened_from_public_portal(): void
    {
        $cabor = CabangOlahraga::create([
            'nama' => 'Cabor Ditutup',
            'status' => 'nonaktif',
        ]);

        $this->get(route('public.cabor.show', $cabor))
            ->assertNotFound();
    }

    public function test_public_structure_page_only_shows_koni_level_management(): void
    {
        Pengurus::create([
            'nama_lengkap' => 'Pengurus KONI',
            'jabatan' => 'Ketua Umum',
            'status' => 'aktif',
        ]);

        $cabor = CabangOlahraga::create([
            'nama' => 'Voli',
            'status' => 'aktif',
        ]);

        Pengurus::create([
            'cabang_olahraga_id' => $cabor->id,
            'nama_lengkap' => 'Pengurus Cabor',
            'jabatan' => 'Ketua Cabor',
            'status' => 'aktif',
        ]);

        $this->get(route('public.struktur.index'))
            ->assertOk()
            ->assertSee('Pengurus KONI')
            ->assertDontSee('Pengurus Cabor');
    }
}
