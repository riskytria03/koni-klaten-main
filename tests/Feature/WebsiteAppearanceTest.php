<?php

namespace Tests\Feature;

use App\Models\CabangOlahraga;
use App\Models\DashboardSetting;
use App\Models\ProfilKoni;
use App\Models\User;
use App\Models\WebsiteAppearanceSetting;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteAppearanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function appearancePayload(string $pageKey = 'home'): array
    {
        $defaults = WebsiteAppearanceSetting::defaultConfig();
        $page = $defaults['pages'][$pageKey];

        return [
            'page_key' => $pageKey,
            'primary_color' => '#A01224',
            'secondary_color' => '#20242B',
            'header_background' => '#FFFFFF',
            'footer_background' => '#17191F',
            'font_family' => 'figtree',
            'global_content' => $defaults['global_content'],
            'overlay_opacity' => $page['overlay_opacity'],
            'background_position' => $page['background_position'],
            'hero_background_color' => $page['hero_background_color'],
            'title_color' => $page['title_color'],
            'description_color' => $page['description_color'],
            'eyebrow_color' => $page['eyebrow_color'],
            'section_background_color' => $page['section_background_color'],
            'section_heading_color' => $page['section_heading_color'],
            'section_text_color' => $page['section_text_color'],
            'accent_color' => $page['accent_color'],
            'button_background' => $page['button_background'],
            'button_text_color' => $page['button_text_color'],
            'sections' => $page['sections'],
        ];
    }

    public function test_home_banner_title_lines_preserve_existing_content_and_follow_draft_and_publish(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $setting = WebsiteAppearanceSetting::current();
        $legacy = $setting->published_config;
        $legacy['pages']['home']['sections']['hero']['title'] = 'Judul lama yang sudah tayang';
        unset($legacy['pages']['home']['sections']['hero']['title_bottom']);
        $setting->update(['draft_config' => $legacy, 'published_config' => $legacy]);

        $this->actingAs($admin)->get(route('admin.website-appearance.edit', ['page' => 'home']))
            ->assertOk()
            ->assertSee('Judul baris atas')
            ->assertSee('Judul baris bawah')
            ->assertSee('value="Judul lama yang sudah tayang"', false);
        $this->get(route('public.home'))->assertOk()
            ->assertSee('<span class="block">Judul lama yang sudah tayang</span>', false);

        $payload = $this->appearancePayload();
        $payload['sections']['hero']['title'] = 'Baris atas baru';
        $payload['sections']['hero']['title_bottom'] = 'Baris bawah baru';
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();

        $this->get(route('public.home'))->assertOk()
            ->assertSee('Judul lama yang sudah tayang')
            ->assertDontSee('Baris bawah baru');
        $this->get(route('public.home').'?appearance_preview=1')->assertOk()
            ->assertSeeInOrder(['<span class="block">Baris atas baru</span>', '<span class="block">Baris bawah baru</span>'], false);

        $this->post(route('admin.website-appearance.publish'), ['page_key' => 'home'])->assertRedirect();
        $this->get(route('public.home'))->assertOk()
            ->assertSeeInOrder(['<span class="block">Baris atas baru</span>', '<span class="block">Baris bawah baru</span>'], false);

        unset($payload['sections']['hero']['title_bottom']);
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('Baris bawah baru', $setting->fresh()->draft_config['pages']['home']['sections']['hero']['title_bottom']);
    }

    public function test_home_banner_bottom_title_can_stand_alone_be_cleared_and_is_validated(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload();
        $payload['sections']['hero']['title'] = '';
        $payload['sections']['hero']['title_bottom'] = '<Judul bawah>';
        $payload['intent'] = 'publish';

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()
            ->assertSee('<span class="block">&lt;Judul bawah&gt;</span>', false);

        $payload['sections']['hero']['title_bottom'] = str_repeat('a', 241);
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasErrors('sections.hero.title_bottom');
        $this->assertSame('<Judul bawah>', WebsiteAppearanceSetting::current()->published_config['pages']['home']['sections']['hero']['title_bottom']);

        $payload['sections']['hero']['title_bottom'] = '';
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()->assertDontSee('&lt;Judul bawah&gt;', false);
    }

    public function test_admin_can_adjust_banner_title_line_sizes_independently(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $setting = WebsiteAppearanceSetting::current();
        $legacy = $setting->published_config;
        unset($legacy['pages']['home']['sections']['hero']['title_size'], $legacy['pages']['home']['sections']['hero']['title_bottom_size']);
        $setting->update(['draft_config' => $legacy, 'published_config' => $legacy]);

        $this->actingAs($admin)->get(route('admin.website-appearance.edit', ['page' => 'home']))
            ->assertOk()
            ->assertSee('Ukuran judul baris atas (%)')
            ->assertSee('Ukuran judul baris bawah (%)')
            ->assertSee('name="sections[hero][title_size]" value="100"', false)
            ->assertSee('name="sections[hero][title_bottom_size]" value="100"', false);

        $payload = $this->appearancePayload();
        $payload['sections']['hero']['title'] = 'Judul atas';
        $payload['sections']['hero']['title_bottom'] = 'Judul bawah';
        $payload['sections']['hero']['title_size'] = '75';
        $payload['sections']['hero']['title_bottom_size'] = '150';
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();

        $this->assertSame(75, $setting->fresh()->draft_config['pages']['home']['sections']['hero']['title_size']);
        $this->assertSame(150, $setting->fresh()->draft_config['pages']['home']['sections']['hero']['title_bottom_size']);
        $this->get(route('public.home'))->assertOk()->assertDontSee('font-size: 75%', false);
        $this->get(route('public.home').'?appearance_preview=1')->assertOk()
            ->assertSee('style="font-size: 75%">Judul atas', false)
            ->assertSee('style="font-size: 150%">Judul bawah', false);

        $this->post(route('admin.website-appearance.publish'), ['page_key' => 'home'])->assertRedirect();
        $this->get(route('public.home'))->assertOk()
            ->assertSee('style="font-size: 75%">Judul atas', false)
            ->assertSee('style="font-size: 150%">Judul bawah', false);

        unset($payload['sections']['hero']['title_size'], $payload['sections']['hero']['title_bottom_size']);
        $this->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(75, $setting->fresh()->draft_config['pages']['home']['sections']['hero']['title_size']);
        $this->assertSame(150, $setting->fresh()->draft_config['pages']['home']['sections']['hero']['title_bottom_size']);
    }

    public function test_banner_title_sizes_validate_range_and_reject_invalid_values(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload();
        $payload['sections']['hero']['title_size'] = 50;
        $payload['sections']['hero']['title_bottom_size'] = 200;
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)->assertSessionHasNoErrors();

        $payload['sections']['hero']['title_size'] = 49;
        $payload['sections']['hero']['title_bottom_size'] = 201;
        $this->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasErrors(['sections.hero.title_size', 'sections.hero.title_bottom_size']);
        $payload['sections']['hero']['title_size'] = 'invalid';
        $payload['sections']['hero']['title_bottom_size'] = '';
        $this->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasErrors(['sections.hero.title_size', 'sections.hero.title_bottom_size']);

        $hero = WebsiteAppearanceSetting::current()->draft_config['pages']['home']['sections']['hero'];
        $this->assertSame(50, $hero['title_size']);
        $this->assertSame(200, $hero['title_bottom_size']);
    }

    public function test_admin_can_control_homepage_portal_card_visibility(): void
    {
        $admin = $this->userWithRole('admin_koni');
        ProfilKoni::current()->update(['logo_path' => 'portal-logo-test.png']);
        $payload = $this->appearancePayload();
        $payload['sections']['hero']['card_title'] = 'Ringkasan Portal Khusus';
        $payload['sections']['hero']['card_cabor_label'] = 'Jumlah cabor khusus kartu';
        $payload['sections']['hero']['card_visible'] = '1';
        $payload['intent'] = 'publish';

        $this->actingAs($admin)->get(route('admin.website-appearance.edit', ['page' => 'home']))
            ->assertOk()
            ->assertSee('Tampilkan kotak Portal Olahraga di website publik');
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasNoErrors();
        $visibleResponse = $this->get(route('public.home'))->assertOk()->assertSee('Ringkasan Portal Khusus');
        preg_match('~<section class="public-page-hero\b.*?</section>~s', $visibleResponse->getContent(), $visibleHero);
        $this->assertNotEmpty($visibleHero);
        $this->assertStringContainsString('portal-logo-test.png', $visibleHero[0]);
        $this->assertStringContainsString('Jumlah cabor khusus kartu', $visibleHero[0]);

        $payload['sections']['hero']['card_visible'] = '0';
        $payload['intent'] = 'save';
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()->assertSee('Ringkasan Portal Khusus');
        $hiddenResponse = $this->get(route('public.home').'?appearance_preview=1')->assertOk()->assertDontSee('Ringkasan Portal Khusus');
        preg_match('~<section class="public-page-hero\b.*?</section>~s', $hiddenResponse->getContent(), $hiddenHero);
        $this->assertNotEmpty($hiddenHero);
        $this->assertStringNotContainsString('portal-logo-test.png', $hiddenHero[0]);
        $this->assertStringNotContainsString('Jumlah cabor khusus kartu', $hiddenHero[0]);
        $this->assertStringContainsString($payload['sections']['hero']['title'], $hiddenHero[0]);

        unset($payload['sections']['hero']['card_visible']);
        $payload['intent'] = 'publish';
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()->assertDontSee('Ringkasan Portal Khusus');

        $payload['sections']['hero']['card_visible'] = '1';
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->get(route('public.home'))->assertOk()->assertSee('Ringkasan Portal Khusus');
    }

    public function test_portal_card_visibility_rejects_invalid_values(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload();
        $payload['sections']['hero']['card_visible'] = 'invalid';

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertSessionHasErrors('sections.hero.card_visible');
    }

    public function test_admin_can_save_separate_public_page_backdrops_as_draft_and_preview_them(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload('home');
        $payload['backdrop'] = UploadedFile::fake()->image('home.jpg', 1200, 600);
        $payload['overlay_opacity'] = 70;
        $payload['background_position'] = 'top';
        $payload['sections']['hero']['title'] = 'KONI Klaten Maju Bersama';
        $payload['global_content']['nav_home'] = 'Halaman Utama';
        $payload['sections']['cabor_preview']['visible'] = false;

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertRedirect(route('admin.website-appearance.edit', ['page' => 'home']));

        $setting = WebsiteAppearanceSetting::query()->firstOrFail();
        $homePath = $setting->draft_config['pages']['home']['backdrop_path'];

        $this->assertNotNull($homePath);
        $this->assertNull($setting->published_config['pages']['home']['backdrop_path']);
        $this->assertSame('KONI Klaten Maju Bersama', $setting->draft_config['pages']['home']['sections']['hero']['title']);
        $this->assertFalse($setting->draft_config['pages']['home']['sections']['cabor_preview']['visible']);
        Storage::disk('public')->assertExists($homePath);

        $this->get(route('public.home'))->assertOk()->assertDontSee($homePath)->assertDontSee('KONI Klaten Maju Bersama')->assertSee('Beranda')->assertDontSee('Halaman Utama');

        $this->actingAs($admin)->get(route('admin.website-appearance.preview', 'home'))
            ->assertRedirect(route('public.home').'?appearance_preview=1');

        $this->actingAs($admin)->get(route('public.home').'?appearance_preview=1')
            ->assertOk()
            ->assertSee($homePath)
            ->assertSee('KONI Klaten Maju Bersama')
            ->assertSee('Halaman Utama')
            ->assertDontSee('Cabang olahraga yang terdaftar di KONI Kabupaten Klaten.');
    }

    public function test_admin_can_edit_content_colors_and_visibility_independently_for_each_public_page(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $homePayload = $this->appearancePayload('home');
        $homePayload['sections']['hero']['title'] = 'Judul khusus beranda';
        $homePayload['global_content']['nav_home'] = 'Halaman Utama';

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $homePayload)->assertRedirect();

        $caborPayload = $this->appearancePayload('cabor');
        $caborPayload['global_content']['nav_home'] = 'Halaman Utama';
        $caborPayload['hero_background_color'] = '#123456';
        $caborPayload['title_color'] = '#F0F0F0';
        $caborPayload['accent_color'] = '#008866';
        $caborPayload['sections']['hero']['title'] = 'Direktori Olahraga Klaten';
        $caborPayload['sections']['results']['visible'] = false;

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $caborPayload)->assertRedirect();

        $setting = WebsiteAppearanceSetting::query()->firstOrFail();
        $this->assertSame('Judul khusus beranda', $setting->draft_config['pages']['home']['sections']['hero']['title']);
        $this->assertSame('Halaman Utama', $setting->draft_config['global_content']['nav_home']);
        $this->assertSame('Direktori Olahraga Klaten', $setting->draft_config['pages']['cabor']['sections']['hero']['title']);
        $this->assertSame('#123456', $setting->draft_config['pages']['cabor']['hero_background_color']);
        $this->assertTrue($setting->draft_config['pages']['home']['sections']['cabor_preview']['visible']);
        $this->assertFalse($setting->draft_config['pages']['cabor']['sections']['results']['visible']);

        $this->actingAs($admin)->get(route('public.cabor.index').'?appearance_preview=1')
            ->assertOk()
            ->assertSee('Direktori Olahraga Klaten')
            ->assertSee('#123456');
    }

    public function test_preview_action_saves_the_latest_form_values_before_opening_public_preview(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload('cabor');
        $payload['intent'] = 'preview';
        $payload['hero_background_color'] = '#123456';
        $payload['title_color'] = '#F0F0F0';
        $payload['sections']['hero']['title'] = 'Preview Cabang Olahraga Terbaru';
        $payload['backdrop'] = UploadedFile::fake()->image('cabor-banner.jpg', 1200, 500);

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertRedirect(route('admin.website-appearance.preview', 'cabor'));

        $setting = WebsiteAppearanceSetting::query()->firstOrFail();
        $draftPage = $setting->draft_config['pages']['cabor'];
        $this->assertSame('#123456', $draftPage['hero_background_color']);
        $this->assertSame('#F0F0F0', $draftPage['title_color']);
        $this->assertSame('Preview Cabang Olahraga Terbaru', $draftPage['sections']['hero']['title']);
        $this->assertNotNull($draftPage['backdrop_path']);
        $this->assertNull($setting->published_config['pages']['cabor']['backdrop_path']);

        $this->actingAs($admin)->get(route('public.cabor.index').'?appearance_preview=1')
            ->assertOk()
            ->assertSee('data-website-page="cabor"', false)
            ->assertSee('data-website-mode="draft-preview"', false)
            ->assertSee('#123456')
            ->assertSee('Preview Cabang Olahraga Terbaru')
            ->assertSee('/storage/'.$draftPage['backdrop_path']);
    }

    public function test_publish_action_saves_latest_form_values_and_publishes_them_in_one_submission(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $payload = $this->appearancePayload('cabor');
        $payload['intent'] = 'publish';
        $payload['hero_background_color'] = '#345678';
        $payload['accent_color'] = '#008866';
        $payload['sections']['hero']['title'] = 'Cabang Olahraga Resmi KONI Klaten';
        $payload['backdrop'] = UploadedFile::fake()->image('published-cabor-banner.jpg', 1200, 500);

        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)
            ->assertRedirect(route('admin.website-appearance.edit', ['page' => 'cabor']));

        $setting = WebsiteAppearanceSetting::query()->firstOrFail();
        $publishedPage = $setting->published_config['pages']['cabor'];
        $this->assertSame('#345678', $publishedPage['hero_background_color']);
        $this->assertSame('#008866', $publishedPage['accent_color']);
        $this->assertSame('Cabang Olahraga Resmi KONI Klaten', $publishedPage['sections']['hero']['title']);
        $this->assertNotNull($publishedPage['backdrop_path']);
        $this->assertNotNull($setting->published_at);

        $this->get(route('public.cabor.index'))
            ->assertOk()
            ->assertSee('data-website-page="cabor"', false)
            ->assertSee('data-website-mode="published"', false)
            ->assertSee('#345678')
            ->assertSee('Cabang Olahraga Resmi KONI Klaten')
            ->assertSee('/storage/'.$publishedPage['backdrop_path']);
    }

    public function test_public_layout_keeps_managed_sections_full_width(): void
    {
        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('.public-site > .website-managed-section', false)
            ->assertSee('width: 100%', false)
            ->assertSee('background-size: cover, cover', false);
    }

    public function test_detail_page_preview_uses_a_real_public_record_when_available(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $cabor = CabangOlahraga::query()->create([
            'nama' => 'Atletik',
            'singkatan' => 'ATL',
            'deskripsi' => 'Cabang olahraga atletik.',
            'status' => 'aktif',
        ]);

        $this->actingAs($admin)->get(route('admin.website-appearance.preview', 'cabor_detail'))
            ->assertRedirect(route('public.cabor.show', $cabor).'?appearance_preview=1');
    }

    public function test_publishing_applies_public_page_backdrops_without_changing_internal_dashboard_backdrop(): void
    {
        $admin = $this->userWithRole('admin_koni');
        $internalSettings = DashboardSetting::current();
        $internalPath = UploadedFile::fake()->image('internal.jpg')->store('dashboard-backdrops', 'public');
        $internalSettings->update(['backdrop_path' => $internalPath]);

        $payload = $this->appearancePayload('home');
        $payload['backdrop'] = UploadedFile::fake()->image('public-home.jpg', 1200, 600);
        $payload['sections']['hero']['title'] = 'Website KONI Terpublikasi';
        $this->actingAs($admin)->put(route('admin.website-appearance.update'), $payload)->assertRedirect();

        $this->actingAs($admin)->post(route('admin.website-appearance.publish'), ['page_key' => 'home'])
            ->assertRedirect(route('admin.website-appearance.edit', ['page' => 'home']));

        $setting = WebsiteAppearanceSetting::query()->firstOrFail();
        $publishedPath = $setting->published_config['pages']['home']['backdrop_path'];

        $this->assertSame($publishedPath, $setting->draft_config['pages']['home']['backdrop_path']);
        $this->assertNotNull($setting->published_at);
        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee($publishedPath)
            ->assertSee('src="/storage/'.$publishedPath.'"', false)
            ->assertSee('Website KONI Terpublikasi');

        $this->actingAs($admin)->get(route('dashboard.admin-koni'))
            ->assertOk()
            ->assertSee($internalPath)
            ->assertDontSee($publishedPath);
    }

    public function test_non_admin_cannot_edit_publish_or_preview_public_website_appearance(): void
    {
        $staff = $this->userWithRole('staff_koni');

        $this->actingAs($staff)->get(route('admin.website-appearance.edit'))->assertForbidden();
        $this->actingAs($staff)->put(route('admin.website-appearance.update'), $this->appearancePayload())->assertForbidden();
        $this->actingAs($staff)->post(route('admin.website-appearance.publish'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.website-appearance.preview', 'home'))->assertForbidden();
    }
}
