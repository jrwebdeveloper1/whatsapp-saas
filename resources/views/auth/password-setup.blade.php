<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set Up Password — PulseWA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-zinc-50 p-4 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <div class="w-full max-w-sm rounded-xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <h1 class="text-base font-semibold">Set up your password</h1>
        <p class="mt-1 text-xs text-zinc-500">Account: {{ $user->email }}</p>

        <form method="POST" action="{{ $postUrl }}" class="mt-4 space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-medium">New Password</label>
                <input type="password" name="password" required minlength="8" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                @error('password') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-medium">Confirm Password</label>
                <input type="password" name="password_confirmation" required minlength="8" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            </div>
            <button type="submit" class="w-full rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">
                Save Password & Sign In
            </button>
        </form>
    </div>
</body>
</html>
