<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Models\CatalogImport;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Services\Social\SocialPostPublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;

class SocialVideoPostController extends Controller
{
    public function create(): View
    {
        return view('posts.video-create', [
            'catalogs' => CatalogImport::query()->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'name']),
            'connections' => SocialConnection::query()
                ->where('active', true)
                ->whereIn('provider', [SocialProvider::TikTok, SocialProvider::YouTube])
                ->orderBy('provider')
                ->get(),
        ]);
    }

    public function store(Request $request, SocialPostPublishingService $publisher): RedirectResponse
    {
        $data = $request->validate([
            'catalog_import_id' => ['required', 'integer', 'exists:catalog_imports,id'],
            'description' => ['required', 'string', 'max:5000'],
            'source' => ['required', 'in:url,upload'],
            'video_url' => ['exclude_unless:source,url', 'required', 'url', 'max:2048'],
            'video_file' => [
                'exclude_unless:source,upload',
                'required',
                'file',
                'mimetypes:video/mp4,video/quicktime,video/webm',
                'extensions:mp4,mov,webm',
                'max:4194304',
            ],
            'connections' => ['required', 'array', 'min:1'],
            'connections.*' => ['required', 'integer', 'distinct', 'exists:social_connections,id'],
            'action' => ['required', 'in:draft,publish'],
        ]);

        $selectedConnectionIds = array_values(array_unique(array_map('intval', $data['connections'])));
        $connections = SocialConnection::query()
            ->whereIn('id', $selectedConnectionIds)
            ->where('active', true)
            ->get();

        if ($connections->count() !== count($selectedConnectionIds)) {
            return back()->withErrors([
                'connections' => 'Select only enabled social accounts.',
            ])->withInput();
        }

        if ($connections->contains(fn (SocialConnection $connection): bool => ! in_array(
            $connection->provider,
            [SocialProvider::TikTok, SocialProvider::YouTube],
            true,
        ))) {
            return back()->withErrors([
                'connections' => 'Video publishing is currently available only for TikTok and YouTube.',
            ])->withInput();
        }

        $tiktokConnections = $connections->where('provider', SocialProvider::TikTok);

        if ($data['action'] === 'draft') {
            if ($connections->count() !== 1 || $tiktokConnections->count() !== 1) {
                return back()->withErrors([
                    'connections' => 'TikTok draft uploads must target one TikTok account.',
                ])->withInput();
            }

            if (! $this->hasGrantedScope($tiktokConnections->first(), 'video.upload')) {
                return back()->withErrors([
                    'connections' => 'Reconnect TikTok and grant the video.upload permission before uploading drafts.',
                ])->withInput();
            }
        } elseif ($tiktokConnections->contains(
            fn (SocialConnection $connection): bool => ! $this->hasGrantedScope($connection, 'video.publish'),
        )) {
            return back()->withErrors([
                'connections' => 'Reconnect TikTok and grant the video.publish permission before publishing.',
            ])->withInput();
        }

        $videoUrl = $data['source'] === 'url' ? trim($data['video_url']) : null;

        if ($videoUrl !== null && strtolower((string) parse_url($videoUrl, PHP_URL_SCHEME)) !== 'https') {
            return back()->withErrors([
                'video_url' => 'Video URLs must use HTTPS.',
            ])->withInput();
        }

        $videoFile = $data['source'] === 'upload' ? $request->file('video_file') : null;
        $storedPath = null;
        $mimeType = $videoFile ? $this->videoMimeType($videoFile->getClientOriginalExtension()) : 'video/mp4';

        if ($videoFile) {
            $storedPath = $videoFile->store('social-videos', 'public');

            if (! is_string($storedPath)) {
                throw new RuntimeException('The video file could not be saved.');
            }

            $videoUrl = url(Storage::disk('public')->url($storedPath));
        }

        $catalog = CatalogImport::query()->findOrFail($data['catalog_import_id']);
        $description = trim($data['description']);
        $post = DB::transaction(function () use ($catalog, $description, $videoUrl, $connections): SocialPost {
            $post = SocialPost::query()->create([
                'title' => $catalog->name,
                'caption' => $description,
                'media_type' => 'video',
                'video_url' => $videoUrl,
                'status' => 'queued',
                'created_by' => session('admin_user_id'),
            ]);

            foreach ($connections as $connection) {
                $post->publications()->create([
                    'social_connection_id' => $connection->id,
                    'provider' => $connection->provider,
                    'status' => 'queued',
                ]);
            }

            return $post;
        });

        $localFilePath = $storedPath !== null ? Storage::disk('public')->path($storedPath) : null;

        foreach ($post->publications()->with('connection')->get() as $publication) {
            if ($data['action'] === 'draft') {
                $publisher->uploadTikTokDraft($publication, $localFilePath, $mimeType);
            } elseif ($publication->provider === SocialProvider::TikTok && $localFilePath !== null) {
                $publisher->publishTikTokVideoFile($publication, $localFilePath, $mimeType);
            } elseif ($publication->provider === SocialProvider::YouTube && $localFilePath !== null) {
                $publisher->publishYouTubeVideoFile($publication, $localFilePath, $mimeType);
            } else {
                $publisher->publish($publication);
            }
        }

        $post->refresh();
        $error = $post->publications()->where('status', 'failed')->value('error');

        if ($error) {
            return redirect()->route('posts.show', $post)->with('error', 'Video publishing failed: '.$error);
        }

        $message = $data['action'] === 'draft'
            ? 'The video was sent to your TikTok inbox. Add or edit its description in TikTok before publishing.'
            : ($post->status === 'published'
                ? 'Video published successfully.'
                : 'Video upload accepted and is processing on the selected platforms.');

        return redirect()->route('posts.show', $post)->with('success', $message);
    }

    private function hasGrantedScope(SocialConnection $connection, string $scope): bool
    {
        $grantedScopes = data_get($connection->metadata, 'scope', '');

        return is_string($grantedScopes)
            && in_array($scope, array_map('trim', explode(',', $grantedScopes)), true);
    }

    private function videoMimeType(string $extension): string
    {
        return match (strtolower($extension)) {
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'webm' => 'video/webm',
            default => throw new RuntimeException('Unsupported video file type.'),
        };
    }
}
