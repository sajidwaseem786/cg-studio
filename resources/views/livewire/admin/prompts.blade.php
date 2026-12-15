<div>
    <x-admin.heading title="Prompt templates" desc="Versioned server-side instruction templates; creative settings and actual media inputs are compiled before generation." />
    <x-admin.card title="Compiler template library">
        <x-admin.table :headers="['Task', 'Revision', 'Template summary', 'Action']">
            @foreach ($rows as $p)
                <tr><td>{{ $p['task'] }}</td><td>{{ $p['revision'] }}</td><td><div style="white-space:normal;max-width:460px">{{ $p['body'] }}</div></td><td><button type="button" disabled title="Editable template revisions are to confirm (decision 32)"><x-admin.icon n="edit" />Edit revision</button></td></tr>
            @endforeach
        </x-admin.table>
        <div class="note">Director Notes are optional and cannot override forced references, locked identity, safety, technical constraints or exact dialogue text. Compilers are versioned with the application code; editing them from the panel is to confirm.</div>
    </x-admin.card>
</div>
