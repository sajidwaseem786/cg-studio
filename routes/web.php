<?php

use App\Http\Controllers\AssetFileController;
use App\Livewire\Assets\FolderExplorer;
use App\Livewire\Assets\Library as AssetLibrary;
use App\Livewire\Assets\Show as AssetShow;
use App\Livewire\Auth\Login;
use App\Livewire\Characters\Index as CharacterIndex;
use App\Livewire\Characters\Show as CharacterShow;
use App\Livewire\Auth\Register;
use App\Livewire\Projects\Create as ProjectCreate;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Livewire\Projects\Edit as ProjectEdit;
use App\Livewire\Projects\Overview as ProjectOverview;
use App\Livewire\Presets\AiModels as AiModelPresets;
use App\Livewire\Story\Index as StoryIndex;
use App\Livewire\World\Previz as WorldPreviz;
use App\Livewire\Presets\Library as PresetLibrary;
use App\Livewire\Projects\Workspace as ProjectWorkspace;
use App\Livewire\Screenplay\Index as ScreenplayIndex;
use App\Livewire\Screenplay\Workspace as ScreenplayWorkspace;
use App\Livewire\Storage\Overview as StorageOverview;
use App\Livewire\Storyboards\Board as StoryboardBoard;
use App\Livewire\Storyboards\Index as StoryboardIndex;
use App\Livewire\Storyboards\Panel as StoryboardPanelEditor;
use App\Livewire\Storyboards\ShotReference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/projects');

// Temporary signed links for the AI provider (fal.ai) to fetch private media. Expire after a few hours.
Route::get('/ai-media/{version}', [AssetFileController::class, 'signed'])->middleware('signed')->name('assets.signed');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');

    Route::get('/projects', ProjectIndex::class)->name('projects.index');
    Route::get('/projects/new', ProjectCreate::class)->name('projects.create');
    Route::get('/projects/{project}', ProjectWorkspace::class)->whereNumber('project')->name('projects.show');
    Route::get('/projects/{project}/edit', ProjectEdit::class)->name('projects.edit');
    Route::get('/presets', PresetLibrary::class)->name('presets.index');
    Route::get('/presets/ai-models', AiModelPresets::class)->name('presets.ai');
    Route::get('/presets/{preset}/media/{kind}', [\App\Http\Controllers\PresetMediaController::class, 'show'])->whereIn('kind', ['image', 'audio', 'video'])->name('presets.media');
    Route::get('/projects/{project}/overview', ProjectOverview::class)->name('projects.overview');
    Route::get('/projects/{project}/story', StoryIndex::class)->name('story.index');
    Route::get('/projects/{project}/world', WorldPreviz::class)->name('world.index');
    Route::get('/projects/{project}/folders/{folder?}', FolderExplorer::class)->name('folders.show');
    Route::get('/projects/{project}/assets', AssetLibrary::class)->name('assets.index');
    Route::get('/projects/{project}/assets/{asset}', AssetShow::class)->name('assets.show');
    Route::get('/projects/{project}/screenplay', ScreenplayIndex::class)->name('screenplay.index');
    Route::get('/projects/{project}/screenplay/analyses/{analysis}', ScreenplayWorkspace::class)->name('screenplay.analysis');
    Route::get('/projects/{project}/characters', CharacterIndex::class)->name('characters.index');
    Route::get('/projects/{project}/characters/{character}', CharacterShow::class)->name('characters.show');
    Route::get('/projects/{project}/storyboards', StoryboardIndex::class)->name('storyboards.index');
    Route::get('/projects/{project}/storyboards/{storyboard}', StoryboardBoard::class)->name('storyboards.board');
    Route::get('/projects/{project}/storyboards/{storyboard}/panels/{panel}', StoryboardPanelEditor::class)->name('storyboards.panel');
    Route::get('/projects/{project}/storyboards/{storyboard}/panels/{panel}/reference', ShotReference::class)->name('storyboards.reference');

    // Module 5 — Cinematic Production Studio
    Route::get('/projects/{project}/shots', \App\Livewire\Shots\Planner::class)->name('shots.index');
    Route::get('/projects/{project}/shots/bridges', \App\Livewire\Shots\Bridges::class)->name('shots.bridges');
    Route::get('/projects/{project}/shots/{shot}', \App\Livewire\Shots\Show::class)->whereNumber('shot')->name('shots.show');
    Route::get('/projects/{project}/generation', \App\Livewire\Generation\Index::class)->name('generation.index');
    Route::get('/projects/{project}/generation/jobs', \App\Livewire\Generation\Jobs::class)->name('generation.jobs');
    Route::get('/projects/{project}/generation/voices', \App\Livewire\Generation\Voices::class)->name('generation.voices');
    Route::get('/projects/{project}/generation/shots/{shot}', \App\Livewire\Generation\Workspace::class)->whereNumber('shot')->name('generation.shot');

    // Module 7 — Review, Upscaling & Post-production
    Route::get('/projects/{project}/post', \App\Livewire\Post\Index::class)->name('post.index');
    Route::get('/projects/{project}/post/review', \App\Livewire\Post\ReviewQueue::class)->name('post.review');
    Route::get('/projects/{project}/post/review/shots/{shot}', \App\Livewire\Post\ReviewPlayer::class)->whereNumber('shot')->name('post.review.shot');
    Route::get('/projects/{project}/post/review/bridges/{bridge}', \App\Livewire\Post\ReviewPlayer::class)->whereNumber('bridge')->name('post.review.bridge');
    Route::get('/projects/{project}/post/review/scenes/{scene}', \App\Livewire\Post\ScenePlayer::class)->name('post.review.scene');
    Route::get('/projects/{project}/post/upscale', \App\Livewire\Post\Upscale::class)->name('post.upscale');
    Route::get('/projects/{project}/post/upscale/jobs', \App\Livewire\Post\UpscaleJobs::class)->name('post.upscale.jobs');
    Route::get('/projects/{project}/post/proxies', \App\Livewire\Post\Proxies::class)->name('post.proxies');
    Route::get('/projects/{project}/post/titles', \App\Livewire\Post\Titles::class)->name('post.titles');
    Route::get('/projects/{project}/post/export', \App\Livewire\Post\Export::class)->name('post.export');
    Route::get('/projects/{project}/post/export/{export}/download', function (\App\Models\Project $project, \App\Models\ResolveExport $export) {
        abort_unless(auth()->user()->can('view', $project) && $export->project_id === $project->id && $export->status === 'ready', 404);
        abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($export->file_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($export->file_path, $export->fileName());
    })->name('post.export.download');

    Route::get('/files/{version}', AssetFileController::class)->name('assets.file');
    Route::get('/account/storage', StorageOverview::class)->name('storage.index');
});