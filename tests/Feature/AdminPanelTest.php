<?php

namespace Tests\Feature;

use App\Livewire\Admin\Ledger;
use App\Livewire\Admin\Models;
use App\Livewire\Admin\Presets;
use App\Livewire\Admin\Pricing;
use App\Livewire\Admin\System;
use App\Livewire\Admin\Users;
use App\Livewire\Admin\VisualCatalogue;
use App\Livewire\Presets\Library;
use App\Models\AdminAudit;
use App\Models\AiGeneration;
use App\Models\LibraryPreset;
use App\Models\PriceRevision;
use App\Models\User;
use App\Models\VisualCatalogueEntry;
use App\Models\VisualCatalogueRevision;
use App\Http\Middleware\TrackPriceVersion;
use App\Services\Ai\FalClient;
use App\Services\Ai\FalException;
use App\Services\Generation\GenerationService;
use App\Support\Admin\Access;
use App\Support\Admin\Platform;
use App\Support\Admin\PriceBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Admin Panel (prompt W): TE-05, VC-04, VC-05, PR-10, FI-04 plus role, audit and safety checks. No paid calls. */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const VIDEO = 'fal-ai/veo3.1/fast/first-last-frame-to-video';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // nothing in these tests may reach fal.ai
    }

    private function admin(string $role = 'Super Admin'): User
    {
        $u = User::factory()->create();
        $u->forceFill(['admin_role' => $role])->save();

        return $u;
    }

    private function confirmed(User $u): static
    {
        return $this->actingAs($u)->withSession(['cg_admin_confirmed_at' => time()]);
    }

    private function entry(): VisualCatalogueEntry
    {
        $e = VisualCatalogueEntry::create(['vc_id' => 'VC-T1', 'key' => 'camera|angle|low', 'name' => 'Low angle', 'category' => 'camera-angle',
            'status' => 'Approved', 'revision' => '1', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>',
            'definition' => 'Original definition.', 'instructions' => 'Original use.', 'hash' => 'x']);
        DB::table('visual_catalogue_aliases')->insert(['alias' => 'low shot', 'vc_id' => 'VC-T1']);

        return $e;
    }

    /* ------------------------------------------------------------------ TE-05 */

    public function test_te05_studio_user_is_denied_every_admin_endpoint_without_internal_data(): void
    {
        config(['cgstudio.ai.fal.key' => 'test-secret-key-value']);
        $user = User::factory()->create();
        foreach (array_keys(Access::pages()) as $page) {
            $r = $this->actingAs($user)->withSession(['cg_admin_confirmed_at' => time()])->get(route('admin.'.$page));
            $r->assertForbidden();
            $body = $r->getContent();
            $this->assertStringNotContainsString('test-secret-key-value', $body);
            $this->assertStringNotContainsString('/ second', $body, 'no internal provider rate');
            $this->assertStringNotContainsString(self::VIDEO, $body);
        }
        $this->actingAs($user)->get(route('admin.confirm'))->assertForbidden();
        // Livewire calls are refused too (boot guard), not only the page routes.
        foreach ([Pricing::class, Models::class, Ledger::class, Presets::class, Users::class, System::class] as $c) {
            Livewire::actingAs($user)->test($c)->assertForbidden();
        }
    }

    public function test_guest_is_sent_to_the_admin_login_page(): void
    {
        $this->get(route('admin.pricing'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.confirm'))->assertRedirect(route('admin.login'));
        $this->get('/admin')->assertRedirect();
        $this->get(route('admin.login'))->assertOk()->assertSee('Administrator sign in')->assertDontSee('Operations overview');
        $this->get(route('projects.index'))->assertRedirect(route('login')); // the Studio keeps its own sign-in
    }

    public function test_admin_login_signs_in_admins_only(): void
    {
        $studio = User::factory()->create();
        Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $studio->email)->set('password', 'password')->call('login')
            ->assertHasErrors('email')->assertSee('not valid for administrator access');
        $this->assertGuest();

        $admin = $this->admin('Moderator');
        Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $admin->email)->set('password', 'wrong')->call('login')->assertHasErrors('email');
        $this->assertGuest();
        Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $admin->email)->set('password', 'password')->call('login')
            ->assertHasNoErrors()->assertRedirect(route('admin.overview'));
        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull(session('cg_admin_confirmed_at'), 'signing in counts as the password confirmation');
        $this->assertTrue(AdminAudit::where('action', 'Admin signed in')->where('user_id', $admin->id)->exists());
        $this->assertTrue(AdminAudit::where('action', 'Admin sign-in refused')->exists());
    }

    public function test_admin_login_is_rate_limited_and_refuses_suspended_admins(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $admin->email)->set('password', 'bad')->call('login');
        }
        Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $admin->email)->set('password', 'password')->call('login')
            ->assertHasErrors('email')->assertSee('Too many attempts');
        $this->assertGuest();

        $suspended = $this->admin('Finance');
        $suspended->forceFill(['suspended_at' => now()])->save();
        Livewire::test(\App\Livewire\Admin\Login::class)->set('email', $suspended->email)->set('password', 'password')->call('login')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_sign_out_returns_to_the_admin_login(): void
    {
        $admin = $this->admin();
        $this->confirmed($admin)->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->assertTrue(AdminAudit::where('action', 'Admin signed out')->exists());
    }

    public function test_admin_must_reconfirm_password_then_every_page_renders(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.pricing'))->assertRedirect(route('admin.confirm'));
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Confirm::class)->set('password', 'wrong')->call('confirm')->assertHasErrors('password');
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Confirm::class)->set('password', 'password')->call('confirm')->assertRedirect();
        $this->entry();
        foreach (array_keys(Access::pages()) as $page) {
            $this->confirmed($admin)->get(route('admin.'.$page))->assertOk()->assertSee('Administration / V1.40', false);
        }
    }

    /* ------------------------------------------------------------------ VC-04 / VC-05 */

    public function test_vc04_publish_updates_studio_asset_without_changing_creative_configuration(): void
    {
        $e = $this->entry();
        $editor = $this->admin('Wiki Editor');
        $newSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"/></svg>';
        $c = Livewire::actingAs($editor)->test(VisualCatalogue::class)->set('entry', 'VC-T1')->call('open', 'draft')
            ->set('form.svg', $newSvg)->set('form.definition', 'Revised definition.')->set('reason', 'Clearer artwork')->call('saveDraft')->assertHasNoErrors();
        // A draft changes nothing in the Studio.
        $this->assertSame('Original definition.', $e->fresh()->definition);
        $this->actingAs($editor)->get(route('wiki.index', ['entry' => 'VC-T1']))->assertSee('Original definition.');

        $draft = VisualCatalogueRevision::where('vc_id', 'VC-T1')->where('state', 'draft')->firstOrFail();
        $c->call('open', 'publish', (string) $draft->id)->set('reason', 'Approved by wiki editor')->call('publish')->assertHasNoErrors();

        $f = $e->fresh();
        $this->assertSame($newSvg, $f->svg);
        $this->assertSame('Revised definition.', $f->definition);
        $this->assertSame(['VC-T1', 'camera|angle|low', 'Low angle', 'camera-angle'], [$f->vc_id, $f->key, $f->name, $f->category]);
        $this->assertSame('VC-T1', DB::table('visual_catalogue_aliases')->where('alias', 'low shot')->value('vc_id'));
        $this->assertSame(['superseded', 'published'], VisualCatalogueRevision::where('vc_id', 'VC-T1')->orderBy('revision')->pluck('state')->all());
        $this->actingAs(User::factory()->create())->get(route('wiki.index', ['entry' => 'VC-T1']))->assertSee('Revised definition.');
        $this->assertTrue(AdminAudit::where('action', 'Visual revision published')->exists());
    }

    public function test_vc05_rollback_restores_prior_visual_as_a_new_audited_revision(): void
    {
        $e = $this->entry();
        $editor = $this->admin('Wiki Editor');
        $this->actingAs($editor);
        $draft = \App\Support\Admin\VisualRevisions::draft($e, ['svg' => '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>', 'definition' => 'Changed.'], 'test');
        \App\Support\Admin\VisualRevisions::publish($draft, 'approve');
        $original = VisualCatalogueRevision::where('vc_id', 'VC-T1')->where('revision', 1)->firstOrFail();

        Livewire::actingAs($editor)->test(VisualCatalogue::class)->set('entry', 'VC-T1')->call('open', 'rollback', (string) $original->id)
            ->set('reason', 'Artwork regression')->call('rollback')->assertHasNoErrors();

        $f = $e->fresh();
        $this->assertSame('Original definition.', $f->definition);
        $this->assertStringContainsString('<rect', $f->svg);
        $new = VisualCatalogueRevision::where('vc_id', 'VC-T1')->orderByDesc('revision')->first();
        $this->assertSame([3, 'published', 1], [$new->revision, $new->state, $new->restores_revision]);
        $this->assertSame(3, VisualCatalogueRevision::where('vc_id', 'VC-T1')->count(), 'history kept, nothing deleted');
        $this->assertTrue(AdminAudit::where('action', 'Visual revision rolled back')->where('reason', 'Artwork regression')->exists());
    }

    public function test_unsafe_svg_is_rejected(): void
    {
        $e = $this->entry();
        $this->actingAs($this->admin('Wiki Editor'));
        $this->expectException(RuntimeException::class);
        \App\Support\Admin\VisualRevisions::draft($e, ['svg' => '<svg onload="alert(1)"></svg>'], 'x');
    }

    /* ------------------------------------------------------------------ PR-10 */

    public function test_pr10_public_submission_is_pending_and_cannot_be_self_approved(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $p = LibraryPreset::create(['user_id' => $owner->id, 'category' => 'camera', 'field' => 'camera|angle', 'field_label' => 'Camera angle',
            'name' => 'My low angle', 'value' => 'Low angle, 24mm', 'is_public' => true]);
        $this->assertSame('pending', $p->fresh()->moderation_status);
        $this->assertFalse(LibraryPreset::visibleTo($other->id)->whereKey($p->id)->exists(), 'pending is not public');

        // The owner cannot approve: no admin access, and saving the preset again keeps it pending.
        $this->actingAs($owner)->withSession(['cg_admin_confirmed_at' => time()])->get(route('admin.presets'))->assertForbidden();
        Livewire::actingAs($owner)->test(Presets::class)->assertForbidden();
        $p->update(['is_public' => false]);
        $p->update(['is_public' => true]);
        $this->assertSame('pending', $p->fresh()->moderation_status);

        // A moderator who owns a preset cannot approve their own either.
        $mod = $this->admin('Moderator');
        $own = LibraryPreset::create(['user_id' => $mod->id, 'category' => 'camera', 'field' => 'camera|angle', 'field_label' => 'Camera angle', 'name' => 'Mod', 'value' => 'v', 'is_public' => true]);
        Livewire::actingAs($mod)->test(Presets::class)->call('open', 'review', (string) $own->id)->set('decision', 'public')->set('reason', 'mine ok')->call('decide')->assertForbidden();
        $this->assertSame('pending', $own->fresh()->moderation_status);

        // A moderator approves the owner's submission: now visible to others; editing content re-submits it.
        Livewire::actingAs($mod)->test(Presets::class)->call('open', 'review', (string) $p->id)->set('decision', 'public')->set('reason', 'Rights confirmed')->call('decide')->assertHasNoErrors();
        $this->assertSame('public', $p->fresh()->moderation_status);
        $this->assertTrue(LibraryPreset::visibleTo($other->id)->whereKey($p->id)->exists());
        $p->fresh()->update(['value' => 'Changed after approval']);
        $this->assertSame('pending', $p->fresh()->moderation_status);
        $this->assertFalse(LibraryPreset::visibleTo($other->id)->whereKey($p->id)->exists());
    }

    public function test_closed_public_sharing_blocks_new_submissions(): void
    {
        Platform::set('public_sharing', false);
        $owner = User::factory()->create();
        $p = LibraryPreset::create(['user_id' => $owner->id, 'category' => 'camera', 'field' => 'camera|angle', 'field_label' => 'Camera angle', 'name' => 'x', 'value' => 'v']);
        $this->expectException(RuntimeException::class);
        $p->update(['is_public' => true]);
    }

    /* ------------------------------------------------------------------ FI-04 */

    private function live(): void
    {
        config(['cgstudio.ai.enabled' => true, 'cgstudio.ai.fal.key' => 'test-key']); // never used: no request is sent
    }

    public function test_fi04_unknown_price_blocks_generation_with_no_free_fallback(): void
    {
        $this->live();
        $gen = app(GenerationService::class);
        $this->assertNotNull($gen->assertModel('video_models', self::VIDEO));

        $finance = $this->admin('Finance');
        Livewire::actingAs($finance)->test(Pricing::class)->call('open', 'price', 'video_models|'.self::VIDEO)
            ->set('price', '')->set('reason', 'Provider price under review')->call('saveRevision')->assertHasNoErrors();
        $rev = PriceRevision::firstOrFail();
        $this->assertNull($rev->new_price);
        $this->assertSame(0.15, $rev->old_price);

        PriceBook::apply();
        $this->assertNull(GenerationService::estimate(config('cgstudio.ai.video_models')[self::VIDEO], 5), 'no free fallback');
        try {
            $gen->assertModel('video_models', self::VIDEO);
            $this->fail('Unknown price did not block');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('No price is set', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_fi04_price_revision_needs_reason_and_takes_effect_on_its_date(): void
    {
        $finance = $this->admin('Finance');
        Livewire::actingAs($finance)->test(Pricing::class)->call('open', 'price', 'video_models|'.self::VIDEO)->set('price', '0.2')->set('reason', '')->call('saveRevision')->assertHasErrors('reason');
        Livewire::actingAs($finance)->test(Pricing::class)->call('open', 'price', 'video_models|'.self::VIDEO)->set('price', '0.2')
            ->set('effective', now()->subDay()->format('Y-m-d\TH:i'))->set('reason', 'Backdated')->call('saveRevision')->assertHasErrors('effective');
        Livewire::actingAs($finance)->test(Pricing::class)->call('open', 'price', 'video_models|'.self::VIDEO)->set('price', '0.2')
            ->set('effective', now()->addDay()->format('Y-m-d\TH:i'))->set('reason', 'Provider increase')->call('saveRevision')->assertHasNoErrors();
        PriceBook::apply();
        $this->assertEquals(0.15, config('cgstudio.ai.video_models')[self::VIDEO]['price'], 'scheduled revision not yet in effect');
        $this->travel(2)->days();
        PriceBook::apply();
        $this->assertEquals(0.2, config('cgstudio.ai.video_models')[self::VIDEO]['price']);
        $this->assertTrue(AdminAudit::where('action', 'Price revision created')->where('reason', 'Provider increase')->exists());
    }

    public function test_fi04_stale_quote_is_refused_until_the_refreshed_quote_is_confirmed(): void
    {
        $user = User::factory()->create();
        $project = $user->projects()->create(['title' => 'Quote', 'type' => 'short_film', 'duration_minutes' => 5]);
        $make = fn () => AiGeneration::create(['project_id' => $project->id, 'user_id' => $user->id, 'purpose' => 'shot_video', 'provider' => 'fal', 'model' => self::VIDEO, 'prompt' => 'test', 'status' => 'queued']);

        $seen = PriceBook::fingerprint();                 // the quote screen was rendered with this price version
        PriceRevision::create(['model_key' => 'video_models|'.self::VIDEO, 'new_price' => 0.3, 'old_price' => 0.15, 'reason' => 't', 'effective_at' => now()->subMinute()]);
        PriceBook::apply();                               // an admin changed the price afterwards
        request()->attributes->set(TrackPriceVersion::SEEN, $seen);
        try {
            $make();
            $this->fail('Stale quote was accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Review the refreshed quote', $e->getMessage());
        }
        $this->assertSame(0, AiGeneration::count(), 'nothing started, nothing charged');

        // The refreshed screen records the new version; confirming again is accepted.
        request()->attributes->set(TrackPriceVersion::SEEN, PriceBook::fingerprint());
        $this->assertNotNull($make());
    }

    public function test_fi04_stale_quote_through_http_middleware(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('projects.index'))->assertOk();
        $this->assertSame(PriceBook::fingerprint(), session(TrackPriceVersion::SEEN));
    }

    /* ------------------------------------------------------------------ roles, safety, audit */

    public function test_roles_are_least_privilege(): void
    {
        $auditor = $this->admin('Auditor');
        $this->confirmed($auditor)->get(route('admin.pricing'))->assertOk()->assertSee('(read-only on this page)');
        foreach ([[Pricing::class, 'saveRevision'], [Models::class, 'saveModel'], [System::class, 'save'], [Ledger::class, 'credit']] as [$c, $m]) {
            Livewire::actingAs($auditor)->test($c)->set('subject', 'video_models|'.self::VIDEO)->set('reason', 'try')->call($m)->assertForbidden();
        }
        $this->assertFalse(Access::canWrite($this->admin('Moderator'), 'pricing'));
        $this->assertTrue(Access::canWrite($this->admin('Finance'), 'pricing'));
        // Only a Super Admin grants roles.
        $support = $this->admin('Support');
        $target = User::factory()->create();
        Livewire::actingAs($support)->test(Users::class)->call('open', 'user', (string) $target->id)->set('role', 'Super Admin')->set('reason', 'escalate')->call('saveUser')->assertForbidden();
        $this->assertNull($target->fresh()->admin_role);
    }

    public function test_last_super_admin_is_kept_and_suspension_signs_out(): void
    {
        $super = $this->admin();
        $other = $this->admin();
        Livewire::actingAs($super)->test(Users::class)->call('open', 'user', (string) $other->id)->set('state', 'suspended')->set('reason', 'Left company')->call('saveUser')->assertHasNoErrors();
        $this->assertNotNull($other->fresh()->suspended_at);
        $this->actingAs($other->fresh())->get(route('projects.index'))->assertRedirect(route('login'));
        $this->assertFalse(Access::isAdmin($other->fresh()));
        // $super is now the only active Super Admin and cannot remove itself.
        Livewire::actingAs($super)->test(Users::class)->call('open', 'user', (string) $super->id)->set('role', '')->set('reason', 'oops')->call('saveUser')->assertHasErrors('reason');
        $this->assertSame('Super Admin', $super->fresh()->admin_role);
    }

    public function test_emergency_stop_blocks_paid_generation_server_side(): void
    {
        $this->live();
        $this->assertTrue(FalClient::configured());
        Livewire::actingAs($this->admin())->test(System::class)->set('form.kill_switch', true)->call('confirmSave')->set('reason', 'Provider incident')->call('save')->assertHasNoErrors();
        $this->assertTrue(Platform::killSwitch());
        $this->assertFalse(FalClient::configured());
        try {
            app(GenerationService::class)->assertModel('video_models', self::VIDEO);
            $this->fail('Generation allowed during emergency stop');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('stopped by the platform administrator', $e->getMessage());
        }
        $this->expectException(FalException::class);
        app(FalClient::class)->submit(self::VIDEO, []);
    }

    public function test_disabled_model_disappears_from_the_studio(): void
    {
        Livewire::actingAs($this->admin('Model Operator'))->test(Models::class)->call('open', 'model', 'video_models|'.self::VIDEO)
            ->set('execution', 'disabled')->set('reason', 'Rights review')->call('saveModel')->assertHasNoErrors();
        $this->assertArrayNotHasKey(self::VIDEO, config('cgstudio.ai.video_models'));
        $this->assertNull(GenerationService::model('video_models', self::VIDEO));
    }

    public function test_credit_adjustment_is_non_transferable_and_audited(): void
    {
        $user = User::factory()->create();
        $before = (int) $user->fresh()->starter_coins;
        Livewire::actingAs($this->admin('Finance'))->test(Ledger::class)->call('open', 'credit')->set('account', $user->email)->set('amount', '250')->set('reason', 'Goodwill for failed job')->call('credit')->assertHasNoErrors();
        $u = $user->fresh();
        $this->assertSame($before + 250, (int) $u->starter_coins);
        $this->assertSame(0, (int) $u->purchased_coins);
        $this->assertTrue(AdminAudit::where('action', 'Coin credit adjustment')->exists());
    }

    public function test_audit_trail_is_append_only(): void
    {
        $this->actingAs($this->admin());
        $a = \App\Support\Admin\Audit::log('Test', 'x', 'y');
        $this->expectException(\LogicException::class);
        $a->update(['action' => 'Tampered']);
    }

    public function test_grant_command(): void
    {
        $u = User::factory()->create();
        $this->artisan('cgstudio:admin', ['email' => $u->email, 'role' => 'Nope'])->assertFailed();
        $this->artisan('cgstudio:admin', ['email' => $u->email, 'role' => 'Moderator'])->assertSuccessful();
        $this->assertSame('Moderator', $u->fresh()->admin_role);
        $this->artisan('cgstudio:admin', ['email' => $u->email, '--revoke' => true])->assertSuccessful();
        $this->assertNull($u->fresh()->admin_role);
    }
}
