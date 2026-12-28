<x-layouts.portal title="User management">
    <header class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">User management</h1>
            <p class="mt-1 text-rs-muted">
                Manage RoadSafe system accounts and access roles.
            </p>
            <div class="lane-line mt-3" aria-hidden="true"></div>
        </div>

        <button type="button" class="btn btn-primary"
                onclick="document.getElementById('add-user-form').classList.toggle('hidden')">
            <x-lucide-user-plus aria-hidden="true" />
            Add user
        </button>
    </header>

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('temporary_password'))
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4">
            <p class="font-semibold text-amber-900">Temporary password</p>
            <p class="mt-1 text-sm text-amber-800">
                Give this temporary password to the new user securely.
            </p>
            <p class="mt-2 font-mono text-lg font-bold">
                {{ session('temporary_password') }}
            </p>
        </div>
    @endif

    <section id="add-user-form" class="card mb-4 hidden p-4">
        <h2 class="mb-3 text-lg font-bold">Create new account</h2>

        <form method="POST" action="{{ route('it.users.store') }}"
              class="grid gap-3 md:grid-cols-2">
            @csrf

            <div class="field">
                <label for="user_id">IC number</label>
                <input
    id="user_id"
    name="user_id"
    class="input"
    type="text"
    maxlength="14"
    placeholder="000000-00-0000"
    required
    oninput="formatIC(this)"
>

<script>
function formatIC(input) {
    let value = input.value.replace(/\D/g, '').slice(0, 12);

    if (value.length > 8) {
        value = value.slice(0, 6) + '-' +
                value.slice(6, 8) + '-' +
                value.slice(8);
    } else if (value.length > 6) {
        value = value.slice(0, 6) + '-' +
                value.slice(6);
    }

    input.value = value;
}
</script>
            </div>

            <div class="field">
                <label for="full_name">Full name</label>
                <input id="full_name" name="full_name" class="input"
                       maxlength="150" required>
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email"
                       class="input" required>
            </div>

            <div class="field">
                <label for="phone_number">Phone number</label>
                <input
    id="phone_number"
    name="phone_number"
    class="input"
    type="tel"
    maxlength="12"
    placeholder="011-10810145"
    oninput="formatPhone(this)"
>

<script>
function formatPhone(input) {
    let digits = input.value.replace(/\D/g, '').slice(0, 11);

    if (digits.length > 3) {
        input.value = digits.slice(0, 3) + '-' + digits.slice(3);
    } else {
        input.value = digits;
    }
}
</script>
            </div>

            <div class="field md:col-span-2">
                <label for="role_id">Account role</label>
                <select id="role_id" name="role_id" class="input" required>
                    <option value="">Select role</option>

                    @foreach (\App\Models\User::ROLE_LABELS as $id => $label)
                        <option value="{{ $id}}"
                            @selected(old('role_id') === $id)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-wrap gap-2 md:col-span-2">
                <button type="submit" class="btn btn-primary">
                    Create account
                </button>
                <button type="reset" class="btn btn-outline">
                    Clear
                </button>
            </div>
        </form>
    </section>

    <section class="card">
       
<div class="flex flex-wrap items-center justify-between gap-3 p-4">
    <div>
        <h2 class="font-bold">Registered users</h2>
        <p class="text-sm text-rs-muted">
            Total accounts: {{ $users->total() }}
        </p>
    </div>

    <form method="GET"
          action="{{ route('it.users.index') }}"
          class="flex flex-wrap items-center gap-2">

        <div class="relative">
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                class="input min-w-64"
                placeholder="Search name, IC or email..."
            >
        </div>

        <button type="submit" class="btn btn-primary">
            <x-lucide-search class="h-4 w-4" />
            Search
        </button>

        @if ($search !== '')
            <a href="{{ route('it.users.index') }}"
               class="btn btn-outline">
                Clear
            </a>
        @endif
    </form>
</div>


<div class="table-wrap overflow-x-auto border-t border-rs-line">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Role</th>
                <th>Status</th>
                <th>Manage</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($users as $user)
                <tr>
                    <td class="font-semibold">
                        {{ $user->full_name }}
                    </td>

                    <td>
                        {{ $user->role_name }}
                    </td>

                    <td>
                        <span class="badge
                            {{ $user->account_status === 'Active'
                                ? 'badge-verified'
                                : ($user->account_status === 'Suspended'
                                    ? 'badge-rejected'
                                    : 'badge-pending') }}">
                            {{ $user->account_status }}
                        </span>
                    </td>

                    <td>
                        <a href="{{ route('it.users.show', $user->user_id) }}"
                           class="btn btn-outline btn-sm">
                            <x-lucide-user-round aria-hidden="true" />
                            Manage
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center text-rs-muted">
                        No users found.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="border-t border-rs-line px-4 py-3">
    {{ $users->links() }}
</div>
    </section>
    <script>
document.querySelectorAll('.user-manage-dropdown').forEach((dropdown) => {
    dropdown.addEventListener('toggle', function () {
        if (this.open) {
            document.querySelectorAll('.user-manage-dropdown').forEach((other) => {
                if (other !== this) {
                    other.open = false;
                }
            });
        }
    });
});
document.querySelectorAll('.user-manage-dropdown').forEach((dropdown) => {
    const arrow = dropdown.querySelector('.manage-arrow');

    dropdown.addEventListener('toggle', function () {
        if (arrow) {
            arrow.style.transform = this.open
                ? 'rotate(180deg)'
                : 'rotate(0deg)';
        }
    });
});
</script>
</x-layouts.portal>
