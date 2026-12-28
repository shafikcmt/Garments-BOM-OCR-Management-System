{{--
    The card beside the form: who is being saved, filled in live, and one link
    per section with its current state. Display only; _form-ui keeps it in step
    with the fields.
--}}
@php($summaryPhoto = isset($user) ? $user->avatarUrl() : null)
<section class="uf-card uf-sum" aria-label="Summary">
    <div class="uf-sum-top">
        <span class="uf-avatar uf-avatar--lg" data-uf-avatar aria-hidden="true">
            @if($summaryPhoto)<img src="{{ $summaryPhoto }}" alt="">@else<i class="bi bi-person"></i>@endif
        </span>
        <div class="uf-sum-who">
            <strong data-uf-name>{{ $user->name ?? 'New user' }}</strong>
            <span data-uf-email>{{ $user->email ?? 'No email yet' }}</span>
        </div>
    </div>
    <div class="uf-pills">
        <span class="uf-pill is-blue" data-uf-dept hidden></span>
        <span class="uf-pill is-blue" data-uf-role hidden></span>
        <span class="uf-pill is-blue" data-uf-admin hidden>Department Admin</span>
        <span class="uf-pill" data-uf-status hidden></span>
    </div>

    <nav class="uf-nav" aria-label="Sections of this form">
        @foreach([
            'uf-profile' => ['bi-person-vcard is-blue', 'Profile and sign-in'],
            'uf-role' => ['bi-diagram-3 is-violet', 'Department and role'],
            'uf-buyers' => ['bi-tags is-amber', 'Buyers'],
            'uf-access' => ['bi-toggles is-sky', 'Portal access'],
            'uf-requisition' => ['bi-signpost-split is-teal', 'Requisition approval'],
            'uf-permissions' => ['bi-shield-check is-green', 'Additional permissions'],
            'uf-password' => ['bi-key is-rose', 'Password'],
        ] as $target => [$navIcon, $navLabel])
            <a href="#{{ $target }}" data-uf-nav="{{ $target }}">
                <i class="bi {{ $navIcon }}" aria-hidden="true"></i>
                <span>{{ $navLabel }}</span>
                <em data-uf-state></em>
            </a>
        @endforeach
    </nav>

    @isset($user)
        <dl class="uf-meta">
            <div><dt>User ID</dt><dd>#{{ $user->id }}</dd></div>
            <div><dt>Joined</dt><dd>{{ optional($user->created_at)->dmyTime() ?? '—' }}</dd></div>
            <div><dt>Last login</dt><dd>{{ $user->last_login_at ? $user->last_login_at->dmyTime() : 'Never' }}</dd></div>
        </dl>
    @endisset
</section>
