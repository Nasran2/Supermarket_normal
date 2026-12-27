@extends('installer.layout')

@section('content')
<div class="intro">
    <h1>Twin POS is installed</h1>
    <p>Your database and administrator account are ready. Sign in with the username and password you created.</p>
    <div class="actions"><a class="button" href="{{ route('login') }}">Go to POS sign-in</a></div>
</div>
<section class="panel">
    <h2>Finish your shop setup</h2>
    <ol>
        <li>Sign in and open Settings to enter your business details, currency and receipt preferences.</li>
        <li>If uploaded logos or product pictures do not appear, open <a href="{{ route('migration.index') }}">Database migrations &amp; maintenance</a> as an administrator and click Storage Link.</li>
        <li>Add your products and opening stock, then check the POS and a receipt print preview before starting sales.</li>
    </ol>
    <p>Keep a backup of the generated .env file and your database. Your database details and administrator account are already saved.</p>
</section>
@endsection
