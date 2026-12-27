<x-layouts.portal title="Manage User">

    <header class="mb-6">
        <a href="{{ route('it.users.index') }}"
           class="mb-3 inline-flex items-center gap-2 text-sm text-rs-muted hover:text-rs-ink">
            <x-lucide-arrow-left class="h-4 w-4" />
            Back to User Management
        </a>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Manage User</h1>
                <p class="mt-1 text-rs-muted">
                    View and manage this user's account.
                </p>
            </div>

            <span class="badge
                {{ $user->account_status === 'Active'
                    ? 'badge-verified'
                    : ($user->account_status === 'Suspended'
                        ? 'badge-rejected'
                        : 'badge-pending') }}">
                {{ $user->account_status }}
            </span>
        </div>
    </header>

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('temporary_password'))
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4">
            <p class="font-semibold text-amber-900">Temporary Password</p>
            <p class="mt-1 text-sm text-amber-800">
                Provide this password securely to the user.
            </p>
            <p class="mt-2 font-mono text-lg font-bold">
                {{ session('temporary_password') }}
            </p>
        </div>
    @endif

    <section class="card mb-4 p-5">
        <h2 class="mb-4 text-lg font-bold">Account Information</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="text-sm text-rs-muted">Full Name</p>
                <p class="font-semibold">{{ $user->full_name }}</p>
            </div>

            <div>
                <p class="text-sm text-rs-muted">User ID</p>
                <p class="font-mono font-semibold">{{ $user->user_id }}</p>
            </div>

            <div>
                <p class="text-sm text-rs-muted">Email Address</p>
                <p class="font-semibold">{{ $user->email }}</p>
            </div>

            <div>
                <p class="text-sm text-rs-muted">Phone Number</p>
                <p class="font-semibold">{{ $user->phone_number ?? '-' }}</p>
            </div>

            <div>
                <p class="text-sm text-rs-muted">Account Role</p>
                <p class="font-semibold">{{ $user->role_name }}</p>
            </div>

            <div>
                <p class="text-sm text-rs-muted">Registration Date</p>
                <p class="font-semibold">
                    {{ \Illuminate\Support\Carbon::parse($user->created_at)->format('j M Y') }}
                </p>
            </div>
        </div>
    </section>

    <section class="card p-5">
        <h2 class="mb-1 text-lg font-bold">Account Actions</h2>
        <p class="mb-4 text-sm text-rs-muted">
            Choose an action to manage this user's account.
        </p>

        <div class="divide-y divide-rs-line">

            <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                <div>
                    <h3 class="font-semibold">Edit Account</h3>
                    <p class="text-sm text-rs-muted">
                        Update personal information and account role.
                    </p>
                </div>

                <button type="button" class="btn btn-outline"
                    onclick="document.getElementById('edit-user-form').classList.toggle('hidden')">
                    Edit Account
                </button>
            </div>

            <div id="edit-user-form" class="hidden py-4">
                <form method="POST"
                      action="{{ route('it.users.update', $user->user_id) }}"
                      class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    @method('PUT')

                    <div class="field">
                        <label>Full Name</label>
                        <input type="text" name="full_name"
                               class="input" value="{{ $user->full_name }}" required>
                    </div>

                    <div class="field">
                        <label>Email</label>
                        <input type="email" name="email"
                               class="input" value="{{ $user->email }}" required>
                    </div>

                    <div class="field">
                        <label>Phone Number</label>
                        <input type="text" name="phone_number"
                               class="input" value="{{ $user->phone_number }}">
                    </div>

                    <div class="field">
                        <label>Account Role</label>
                        <select name="role_id" class="input" required>
                            <option value="ROL0001" @selected($user->role_id === 'ROL0001')>Public</option>
                            <option value="ROL0002" @selected($user->role_id === 'ROL0002')>Traffic Police</option>
                            <option value="ROL0003" @selected($user->role_id === 'ROL0003')>Road Inspector</option>
                            <option value="ROL0004" @selected($user->role_id === 'ROL0004')>IT Officer</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2 flex gap-2">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <button type="button" class="btn btn-outline"
                            onclick="document.getElementById('edit-user-form').classList.add('hidden')">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                <div>
                    <h3 class="font-semibold">Reset Password</h3>
                    <p class="text-sm text-rs-muted">
                        Generate a new temporary password.
                    </p>
                </div>

                <form method="POST"
                      action="{{ route('it.users.reset-password', $user->user_id) }}"
                      onsubmit="return confirm('Reset this user password?')">
                    @csrf
                    <button type="submit" class="btn btn-outline">
                        Reset Password
                    </button>
                </form>
            </div>

            @if (Auth::id() !== $user->user_id)
                <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                    <div>
                        <h3 class="font-semibold">
                            {{ $user->account_status === 'Active' ? 'Suspend Account' : 'Activate Account' }}
                        </h3>
                        <p class="text-sm text-rs-muted">
                            {{ $user->account_status === 'Active'
                                ? 'Temporarily prevent this user from accessing RoadSafe.'
                                : 'Allow this user to access RoadSafe again.' }}
                        </p>
                    </div>

                    <form method="POST"
                          action="{{ route('it.users.toggle-status', $user->user_id) }}"
                          onsubmit="return confirm('Change this account status?')">
                        @csrf
                        <button type="submit" class="btn btn-outline">
                            {{ $user->account_status === 'Active' ? 'Suspend Account' : 'Activate Account' }}
                        </button>
                    </form>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                <div>
                    <h3 class="font-semibold text-rs-red">Delete User</h3>
                    <p class="text-sm text-rs-muted">
                        Remove this account from the active user list.
                    </p>
                </div>

                <form method="POST"
                      action="{{ route('it.users.destroy', $user->user_id) }}"
                      onsubmit="return confirm('Soft delete this user? The database record will be retained.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline">
                        Delete User
                    </button>
                </form>
            </div>

        </div>
    </section>

</x-layouts.portal>
