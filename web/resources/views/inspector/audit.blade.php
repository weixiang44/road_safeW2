<x-layouts.portal title="Inspector audit log" heading="Audit log" subheading="Changes to inspection data (latest 100)">
    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        <section class="card" aria-labelledby="audit-heading">
            <div class="card-head"><h2 id="audit-heading">Database activity</h2></div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-rs-line">
                            @foreach (['No.', 'Date and time', 'Table', 'Operation', 'Database user', 'Data'] as $head)
                                <th scope="col" class="px-3 py-2">{{ $head }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b border-rs-line align-top">
                                <td class="px-3 py-2">{{ data_get($row, 'audit_id') }}</td>
                                <td class="px-3 py-2">{{ data_get($row, 'changed_at') }}</td>
                                <td class="px-3 py-2">{{ data_get($row, 'table_name') }}</td>
                                <td class="px-3 py-2 font-semibold">{{ data_get($row, 'operation') }}</td>
                                <td class="px-3 py-2">{{ data_get($row, 'db_user') }}</td>
                                <td class="px-3 py-2">
                                    <details>
                                        <summary class="cursor-pointer text-rs-blue underline">View</summary>
                                        <p class="max-w-md break-all"><strong>Before:</strong> {{ data_get($row, 'old_data') ?? '-' }}</p>
                                        <p class="max-w-md break-all"><strong>After:</strong> {{ data_get($row, 'new_data') ?? '-' }}</p>
                                    </details>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-3 text-rs-muted">No changes recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.portal>