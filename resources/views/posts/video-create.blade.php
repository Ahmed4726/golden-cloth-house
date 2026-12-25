@extends('layouts.app')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <div class="text-uppercase small fw-semibold text-primary mb-1">Social publishing</div>
            <h1 class="h2 fw-bold mb-1">Video composer</h1>
            <p class="text-secondary mb-0">Prepare a catalog video and send it to TikTok or YouTube.</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('posts.index') }}">Back to social posts</a>
    </div>

    @if ($catalogs->isEmpty())
        <div class="alert alert-warning">
            Add a PDF catalog before creating a catalog video.
            <a href="{{ route('catalog-imports.create') }}" class="alert-link">Create a PDF catalog</a>.
        </div>
    @endif

    <form method="POST" action="{{ route('video-posts.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-4">
            <div class="col-12 col-xl-8">
                <section class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Video details</h2>
                        <div class="mb-3">
                            <label for="catalog_import_id" class="form-label">PDF catalog</label>
                            <select class="form-select @error('catalog_import_id') is-invalid @enderror" id="catalog_import_id" name="catalog_import_id" required>
                                <option value="">Choose a catalog title</option>
                                @foreach ($catalogs as $catalog)
                                    <option value="{{ $catalog->id }}" @selected(old('catalog_import_id') == $catalog->id)>
                                        {{ $catalog->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('catalog_import_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div>
                            <label for="description" class="form-label">Video description</label>
                            <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="5" maxlength="5000" required>{{ old('description') }}</textarea>
                            <div class="form-text">For TikTok inbox drafts, the TikTok API does not attach this description. Add or edit it in TikTok before publishing.</div>
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </section>

                <section class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Video source</h2>
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="source" id="source-url" value="url" @checked(old('source', 'upload') === 'url')>
                                <label class="form-check-label" for="source-url">Use a video URL</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="source" id="source-upload" value="upload" @checked(old('source', 'upload') === 'upload')>
                                <label class="form-check-label" for="source-upload">Upload from this device</label>
                            </div>
                        </div>

                        <div class="mb-3" data-source-panel="url">
                            <label for="video_url" class="form-label">HTTPS video URL</label>
                            <input class="form-control @error('video_url') is-invalid @enderror" type="url" id="video_url" name="video_url" value="{{ old('video_url') }}" placeholder="https://example.com/video.mp4">
                            <div class="form-text">TikTok must be able to download URL-sourced videos from a publicly accessible HTTPS address on a verified domain. A local upload uses TikTok's direct file-upload flow instead.</div>
                            @error('video_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div data-source-panel="upload">
                            <label for="video_file" class="form-label">Video file</label>
                            <input class="form-control @error('video_file') is-invalid @enderror" type="file" id="video_file" name="video_file" accept=".mp4,.mov,.webm,video/mp4,video/quicktime,video/webm">
                            <div class="form-text">MP4, MOV, or WebM, up to 4 GB.</div>
                            @error('video_file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-12 col-xl-4">
                <section class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-3">Social accounts</h2>
                        @forelse ($connections as $connection)
                            <label class="d-flex align-items-start gap-3 border rounded-3 p-3 mb-2">
                                <input class="form-check-input mt-1" type="checkbox" name="connections[]" value="{{ $connection->id }}" @checked(in_array((string) $connection->id, array_map('strval', (array) old('connections', [])), true))>
                                <span>
                                    <span class="d-block fw-semibold">{{ ucfirst($connection->provider->value) }}</span>
                                    <span class="small text-secondary">{{ $connection->name }}</span>
                                </span>
                            </label>
                        @empty
                            <p class="text-secondary">Connect a TikTok or YouTube account to publish videos.</p>
                        @endforelse
                        @error('connections')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        @error('connections.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        <a class="btn btn-sm btn-outline-secondary mt-2" href="{{ route('connections.index') }}">Manage connections</a>
                    </div>
                </section>

                <section class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-2">Choose what happens next</h2>
                        <p class="small text-secondary">Draft upload is available for one TikTok account. Publishing sends the video to each selected supported account.</p>
                        <button class="btn btn-outline-dark w-100 mb-2" type="submit" name="action" value="draft" @disabled($catalogs->isEmpty())>
                            <i class="fa-regular fa-floppy-disk me-2"></i>Upload as TikTok draft
                        </button>
                        <button class="btn btn-dark w-100" type="submit" name="action" value="publish" @disabled($catalogs->isEmpty())>
                            <i class="fa-solid fa-paper-plane me-2"></i>Upload and publish
                        </button>
                    </div>
                </section>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        (() => {
            const sourceInputs = document.querySelectorAll('input[name="source"]');
            const panels = document.querySelectorAll('[data-source-panel]');
            const urlInput = document.getElementById('video_url');
            const fileInput = document.getElementById('video_file');

            const updateSource = () => {
                const source = document.querySelector('input[name="source"]:checked')?.value;

                panels.forEach((panel) => {
                    panel.hidden = panel.dataset.sourcePanel !== source;
                });
                urlInput.required = source === 'url';
                fileInput.required = source === 'upload';
            };

            sourceInputs.forEach((input) => input.addEventListener('change', updateSource));
            updateSource();
        })();
    </script>
@endpush
