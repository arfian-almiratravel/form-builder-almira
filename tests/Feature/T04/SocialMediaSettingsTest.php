<?php

namespace Tests\Feature\T04;

use App\Models\ActivityLog;
use App\Models\SocialMediaSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class SocialMediaSettingsTest extends T04TestCase
{
    private const DEFAULT_LINKS = [
        ['platform' => 'instagram', 'label' => 'Instagram', 'url' => 'https://www.instagram.com/almiratravelofficial/'],
        ['platform' => 'tiktok', 'label' => 'TikTok', 'url' => 'https://www.tiktok.com/@almiratravel_official'],
        ['platform' => 'facebook', 'label' => 'Facebook', 'url' => 'https://www.facebook.com/travelalmira'],
        ['platform' => 'youtube', 'label' => 'YouTube', 'url' => 'https://www.youtube.com/channel/UCm3q8zWjouBe4nuD-oRw3eQ'],
        ['platform' => 'linkedin', 'label' => 'LinkedIn', 'url' => 'https://www.linkedin.com/company/almira-travel/about/'],
    ];

    public function test_admin_page_shows_seeded_links_and_requires_permission(): void
    {
        $admin = User::factory()->admin()->create();
        $cs = User::factory()->create();

        $this->actingAs($cs)
            ->get(route('admin.settings.social-media.edit'))
            ->assertForbidden();

        $this->actingAs($cs)
            ->put(route('admin.settings.social-media.update'), [
                'instagram_url' => 'https://www.instagram.com/contoh/',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.settings.social-media.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/social-media')
                ->where('socialMedia.instagram_url', self::DEFAULT_LINKS[0]['url'])
                ->where('socialMedia.tiktok_url', self::DEFAULT_LINKS[1]['url'])
                ->where('socialMedia.facebook_url', self::DEFAULT_LINKS[2]['url'])
                ->where('socialMedia.youtube_url', self::DEFAULT_LINKS[3]['url'])
                ->where('socialMedia.linkedin_url', self::DEFAULT_LINKS[4]['url'])
                ->where('socialMedia.updated_at', fn ($value) => is_string($value) && $value !== '')
                ->where('auth.can.manageSocialMedia', true)
            );
    }

    public function test_admin_update_validates_urls_normalizes_empty_values_and_logs_safe_activity(): void
    {
        $admin = User::factory()->admin()->create();
        $editUrl = route('admin.settings.social-media.edit');
        $updateUrl = route('admin.settings.social-media.update');

        $invalidPayloads = [
            ['instagram_url' => 'http://www.instagram.com/almira'],
            ['instagram_url' => 'javascript:alert(1)'],
            ['instagram_url' => 'https://localhost/instagram'],
            ['instagram_url' => 'https://127.0.0.1/instagram'],
            ['instagram_url' => 'https://192.168.1.5/instagram'],
            ['instagram_url' => 'https://user:pass@www.instagram.com/almira'],
            ['instagram_url' => 'https://www.instagram.com/almira def'],
            ['instagram_url' => 'https://www.instagram.com/'.str_repeat('a', 2048)],
            ['tiktok_url' => 'ftp://www.tiktok.com/@almira'],
            ['facebook_url' => ['https://www.facebook.com/travelalmira']],
        ];

        foreach ($invalidPayloads as $payload) {
            $field = array_key_first($payload);
            $this->actingAs($admin)
                ->from($editUrl)
                ->put($updateUrl, $payload)
                ->assertSessionHasErrors((string) $field);
        }

        $this->assertSame(0, ActivityLog::query()->where('action', 'social_media_updated')->count());
        $this->assertSame(self::DEFAULT_LINKS[0]['url'], SocialMediaSetting::current()->instagram_url);

        $this->actingAs($admin)
            ->from($editUrl)
            ->put($updateUrl, [
                'instagram_url' => ' https://www.instagram.com/almiratravelofficial/ ',
                'tiktok_url' => '',
                'facebook_url' => null,
                'youtube_url' => 'https://www.youtube.com/@almiratravel',
                'linkedin_url' => '',
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success', 'Tautan sosial media disimpan.');

        $setting = SocialMediaSetting::current();

        $this->assertSame('https://www.instagram.com/almiratravelofficial/', $setting->instagram_url);
        $this->assertNull($setting->tiktok_url);
        $this->assertNull($setting->facebook_url);
        $this->assertSame('https://www.youtube.com/@almiratravel', $setting->youtube_url);
        $this->assertNull($setting->linkedin_url);
        $this->assertSame($admin->id, $setting->updated_by);
        $this->assertSame(['instagram', 'youtube'], $setting->configuredPlatforms());

        $log = ActivityLog::query()->where('action', 'social_media_updated')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEquals([
            'configured_platforms' => ['instagram', 'youtube'],
            'configured_count' => 2,
        ], $log->metadata);

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/social-media')
                ->where('socialMedia.instagram_url', 'https://www.instagram.com/almiratravelofficial/')
                ->where('socialMedia.tiktok_url', null)
                ->where('socialMedia.facebook_url', null)
                ->where('socialMedia.youtube_url', 'https://www.youtube.com/@almiratravel')
                ->where('socialMedia.linkedin_url', null)
            );
    }

    public function test_public_standalone_form_exposes_social_links_in_configured_order_and_embed_hides_them(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Sosial Media');

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('socialLinks', self::DEFAULT_LINKS)
            );

        $this->get(route('forms.fill', ['form' => $form, 'submitted' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('socialLinks', self::DEFAULT_LINKS)
            );

        $this->get(route('forms.fill', ['form' => $form, 'embed' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('socialLinks', [])
            );

        $this->get(route('forms.fill', ['form' => $form, 'submitted' => 1, 'embed' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('submitted', true)
                ->where('socialLinks', [])
            );
    }

    public function test_clearing_all_links_hides_social_media_from_public_form(): void
    {
        $admin = User::factory()->admin()->create();
        $form = $this->publishFields($admin, [
            $this->textField('fld_nama', 'nama', ['label' => 'Nama']),
        ], 'Form Tanpa Sosial Media');

        $this->actingAs($admin)
            ->put(route('admin.settings.social-media.update'), [
                'instagram_url' => '',
                'tiktok_url' => '',
                'facebook_url' => '',
                'youtube_url' => '',
                'linkedin_url' => '',
            ])
            ->assertSessionHas('success', 'Tautan sosial media disimpan.');

        $this->assertSame([], SocialMediaSetting::current()->links());

        $this->get(route('forms.fill', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('forms/fill')
                ->where('socialLinks', [])
            );
    }
}
