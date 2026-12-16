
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
                    <option value="ROL0002">Traffic Police</option>
                    <option value="ROL0003">Road Inspector</option>
                    <option value="ROL0004">IT Officer</option>
                    <option value="ROL0001">Public</option>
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
                        <th>IC number</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td class="whitespace-nowrap font-mono text-sm">
                                {{ $user->user_id }}
                            </td>
                            <td class="font-semibold">{{ $user->full_name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>{{ $user->phone_number ?? '-' }}</td>
                            <td>{{ $user->role_name }}</td>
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
                            <td class="whitespace-nowrap">
                                {{ \Illuminate\Support\Carbon::parse($user->created_at)->format('j M Y') }}
                            </td>
                            
<td>
    
<div class="relative inline-block z-30">
    <details class="relative user-manage-dropdown">
       <summary class="btn btn-outline list-none flex items-center justify-between gap-2">
    Manage

    <x-lucide-chevron-down
        class="h-4 w-4 transition-transform duration-200 manage-arrow"
    />
</summary>

        <div class="mt-2 w-48 rounded-lg border border-rs-line bg-white p-2 shadow-lg">

            {{-- Edit --}}
           <button
    type="button"
    class="w-full rounded-md px-3 py-2 text-left text-sm hover:bg-rs-canvas"
    onclick="
        this.closest('details').open = false;
        document.getElementById('edit-user-{{ $user->user_id }}').classList.remove('hidden');
    ">
    Edit account
</button>

            {{-- Reset Password --}}
            <form method="POST"
                  action="{{ route('it.users.reset-password', $user->user_id) }}"
                  onsubmit="return confirm('Are you sure you want to reset this user password?');">
                @csrf
                <button type="submit"
                        class="w-full rounded-md px-3 py-2 text-left text-sm hover:bg-rs-canvas">
                    Reset password
                </button>
            </form>

            {{-- Suspend / Activate --}}
            @if (Auth::id() !== $user->user_id)
                <form method="POST"
                      action="{{ route('it.users.toggle-status', $user->user_id) }}"
                      onsubmit="return confirm('Are you sure you want to {{ $user->account_status === 'Active' ? 'suspend' : 'activate' }} this account?');">
                    @csrf
                    <button type="submit"
                            class="w-full rounded-md px-3 py-2 text-left text-sm hover:bg-rs-canvas">
                        {{ $user->account_status === 'Active' ? 'Suspend account' : 'Activate account' }}
                    </button>
                </form>
            @endif

            {{-- Delete --}}
            <div class="my-1 border-t border-rs-line"></div>

            <form method="POST"
                  action="{{ route('it.users.destroy', $user->user_id) }}"
                  onsubmit="return confirm('Are you sure you want to delete this user account? This action cannot be undone.');">
                @csrf
                @method('DELETE')

                <button type="submit"
                        class="w-full rounded-md px-3 py-2 text-left text-sm text-rs-red hover:bg-rs-red-100">
                    Delete account
                </button>
            </form>

        </div>
    </details>
</div>


    {{-- Edit User Form --}}
    <div id="edit-user-{{ $user->user_id }}"
         class="hidden mt-3 min-w-64 rounded-lg border border-rs-line p-3">

        <h3 class="mb-3 font-bold">Edit User Account</h3>

        <form method="POST"
              action="{{ route('it.users.update', $user->user_id) }}"
              class="grid gap-3">
            @csrf
            @method('PUT')

            <div class="field">
                <label>Full name</label>
                <input type="text" name="full_name"
                       class="input"
                       value="{{ $user->full_name }}" required>
            </div>

            <div class="field">
                <label>Email</label>
                <input type="email" name="email"
                       class="input"
                       value="{{ $user->email }}" required>
            </div>

            <div class="field">
                <label>Phone number</label>
                <input type="text" name="phone_number"
                       class="input"
                       value="{{ $user->phone_number }}">
            </div>

            <div class="field">
                <label>Account role</label>
                <select name="role_id" class="input" required>
                    <option value="ROL0001" {{ $user->role_id == 'ROL0001' ? 'selected' : '' }}>Public</option>
                    <option value="ROL0002" {{ $user->role_id == 'ROL0002' ? 'selected' : '' }}>Traffic Police</option>
                    <option value="ROL0003" {{ $user->role_id == 'ROL0003' ? 'selected' : '' }}>Road Inspector</option>
                    <option value="ROL0004" {{ $user->role_id == 'ROL0004' ? 'selected' : '' }}>IT Officer</option>
                </select>
            </div>

            <div class="field">
                <label>Account status</label>
                <select name="account_status" class="input" required>
                    <option value="Active" {{ $user->account_status == 'Active' ? 'selected' : '' }}>Active</option>
                    <option value="Pending" {{ $user->account_status == 'Pending' ? 'selected' : '' }}>Pending</option>
                    <option value="Suspended" {{ $user->account_status == 'Suspended' ? 'selected' : '' }}>Suspended</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">
                    Save Changes
                </button>

                <button type="button" class="btn btn-outline"
                        onclick="document.getElementById('edit-user-{{ $user->user_id }}').classList.add('hidden')">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-rs-muted">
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
