<x-layouts.public title="Change Password">
    <div class="flex flex-1 items-center justify-center bg-rs-navy px-4 py-8">
        <div class="mx-auto w-full max-w-xl rounded-outer bg-white p-5 shadow-[0_20px_50px_rgba(0,0,0,0.35)] sm:p-8">

            <h1 class="text-xl font-bold text-rs-ink">
                Change Your Password
            </h1>

            <div class="lane-line mb-3 mt-2" aria-hidden="true"></div>

            <p class="text-sm text-gray-600">
                Your account is using a temporary password.
                Please create a new password before continuing.
            </p>

            <x-flash />

            
<form method="POST"
      action="{{ route('password.update-first') }}"
      class="grid gap-3"
      data-no-confirm>
    @csrf

    <div class="field">
        <label for="password">New Password</label>
        <x-password-input
            id="password"
            name="password"
            autocomplete="new-password"
            required
        />
        @error('password')
    <p class="field-error">{{ $message }}</p>
@enderror
    </div>

    <div class="field">
        <label for="password_confirmation">Confirm New Password</label>
        <x-password-input
            id="password_confirmation"
            name="password_confirmation"
            autocomplete="new-password"
            required
        />
        @error('password_confirmation')
    <p class="field-error">{{ $message }}</p>
@enderror
    </div>

    <button type="submit" class="btn btn-primary mt-1 w-full">
        <span data-label>Change Password</span>
    </button>
</form>

        </div>
    </div>

    <script>
        function togglePassword(inputId, button) {
            const input = document.getElementById(inputId);

            if (input.type === 'password') {
                input.type = 'text';
                button.textContent = 'Hide';
            } else {
                input.type = 'password';
                button.textContent = 'Show';
            }
        }
    </script>
</x-layouts.public>
