<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Admin Panel</title>
    @include('partials.head-favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/navbar.css') }}">
    <style>
        .settings-card {
            background: #fff;
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
        }
        .settings-card .form-label {
            font-weight: 600;
            color: #145c3a;
        }
    </style>
</head>
<body>
    @include('partials.portal-navbar')

    <div class="container main-container" style="max-width: 760px;">
        <div class="mb-4">
            <h1 class="text-white mb-2"><i class="bi bi-gear"></i> Settings</h1>
            <p class="text-white-50 mb-0">Control when the public registration form closes and what visitors see after it expires.</p>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="settings-card">
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label" for="expires_at">Form Date/Time (Expire Form Date)</label>
                    <input
                        type="datetime-local"
                        class="form-control @error('expires_at') is-invalid @enderror"
                        id="expires_at"
                        name="expires_at"
                        value="{{ old('expires_at', $setting->expiresAtForInput()) }}"
                    >
                    <div class="form-text">Use Pakistan time. The home page countdown follows this exact date and time.</div>
                    @error('expires_at')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="message_title">Message Title</label>
                    <input
                        type="text"
                        class="form-control @error('message_title') is-invalid @enderror"
                        id="message_title"
                        name="message_title"
                        maxlength="255"
                        value="{{ old('message_title', $setting->message_title) }}"
                    >
                    @error('message_title')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="message_description">Message Description</label>
                    <textarea
                        class="form-control @error('message_description') is-invalid @enderror"
                        id="message_description"
                        name="message_description"
                        rows="4"
                    >{{ old('message_description', $setting->message_description) }}</textarea>
                    @error('message_description')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-check form-switch mb-4">
                    <input type="hidden" name="is_active" value="0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="is_active"
                        name="is_active"
                        value="1"
                        @checked((string) old('is_active', $setting->is_active ? '1' : '0') === '1')
                    >
                    <label class="form-check-label" for="is_active">Active / Inactive</label>
                    <div class="form-text">Active shows a countdown on the home page until the expire date. After that date the form is removed and this message opens in a popup.</div>
                </div>

                <button type="submit" class="btn btn-success px-4">
                    <i class="bi bi-check2-circle"></i> Update
                </button>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
