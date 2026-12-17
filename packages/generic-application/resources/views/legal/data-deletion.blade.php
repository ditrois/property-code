@php
    $eyebrow  = 'Legal';
    $heading  = 'Data Deletion Instructions';
    $effective = '16 May 2026';
@endphp

@extends('legal._layout', compact('eyebrow', 'heading', 'effective'))

@section('title', 'Data Deletion Instructions — ' . \App\Support\CatalogueProfile::name())
@section('description', 'How to request deletion of your personal data and revoke our access to your connected Threads account.')
@section('robots', 'index, follow')

@section('legal-content')
    <article class="legal-prose">
        {{-- ============== ENGLISH ============== --}}
        <a id="en" class="lang-anchor"></a>
        <h2>What you can request</h2>
        <p>
            You can request that {{ \App\Support\CatalogueProfile::name() }} delete:
        </p>
        <ul>
            <li>Your Threads access token and the connected-account record we store on your behalf.</li>
            <li>Posts we created on your behalf (metadata: post ID, URL, timestamp). Note that the posts themselves on threads.net are owned by your Threads account and can be deleted by you directly.</li>
            <li>Inquiry data (name, phone, email) you previously submitted to us via WhatsApp or our forms.</li>
        </ul>

        <h2>How to request deletion</h2>
        <ol class="list-decimal pl-5 space-y-2">
            <li>Send a WhatsApp message to @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())<a href="{{ $catalogueContact }}">WhatsApp</a>@else {{ \App\Support\CatalogueProfile::name() }} @endif.</li>
            <li>Include the email address, Threads username, or phone number associated with your data so we can identify the right records.</li>
            <li>State clearly: \"I request deletion of my data under the Privacy Policy.\"</li>
        </ol>
        <p>
            We will confirm receipt within 3 business days and complete the deletion within 30 days, except where we are required to retain certain records by Indonesian law (in which case we will tell you what we are keeping and why).
        </p>

        <h2>Revoking Threads access directly</h2>
        <p>You can also revoke our app's access to your Threads account at any time, without contacting us:</p>
        <ol class="list-decimal pl-5 space-y-2">
            <li>Open <a href="https://www.threads.net/settings/account">threads.net/settings/account</a> on a device where you are signed in.</li>
            <li>Go to <strong>Privacy</strong> → <strong>Apps and websites</strong>.</li>
            <li>Find <strong>{{ \App\Support\CatalogueProfile::name() }}</strong> in the list and tap <strong>Remove</strong>.</li>
        </ol>
        <p>
            Revoking access prevents us from posting on your account in the future, but does not by itself remove records we have already stored. To also delete the stored records, follow the WhatsApp request flow above.
        </p>

        <hr class="lang-divider">

        {{-- ============== BAHASA INDONESIA ============== --}}
        <a id="id" class="lang-anchor"></a>
        <h2>Apa yang Dapat Anda Minta</h2>
        <p>Anda dapat meminta {{ \App\Support\CatalogueProfile::name() }} untuk menghapus:</p>
        <ul>
            <li>Access token Threads Anda dan record akun terhubung yang kami simpan atas nama Anda.</li>
            <li>Posting yang kami buat atas nama Anda (metadata: post ID, URL, waktu). Posting di threads.net itu sendiri adalah milik akun Threads Anda dan dapat Anda hapus langsung.</li>
            <li>Data inquiry (nama, telepon, email) yang sebelumnya Anda kirim ke kami via WhatsApp atau formulir.</li>
        </ul>

        <h2>Cara Meminta Penghapusan</h2>
        <ol class="list-decimal pl-5 space-y-2">
            <li>Kirim pesan WhatsApp ke @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())<a href="{{ $catalogueContact }}">WhatsApp</a>@else {{ \App\Support\CatalogueProfile::name() }} @endif.</li>
            <li>Sertakan email, username Threads, atau nomor telepon yang terkait dengan data Anda agar kami dapat mengidentifikasi record yang tepat.</li>
            <li>Tulis jelas: \"Saya meminta penghapusan data saya sesuai Kebijakan Privasi.\"</li>
        </ol>
        <p>
            Kami akan mengonfirmasi penerimaan dalam 3 hari kerja dan menyelesaikan penghapusan dalam 30 hari, kecuali bila kami diwajibkan oleh hukum Indonesia untuk menyimpan record tertentu (dalam hal demikian kami akan memberi tahu apa yang kami simpan dan alasannya).
        </p>

        <h2>Mencabut Akses Threads Secara Langsung</h2>
        <p>Anda juga dapat mencabut akses aplikasi kami ke akun Threads Anda kapan saja, tanpa menghubungi kami:</p>
        <ol class="list-decimal pl-5 space-y-2">
            <li>Buka <a href="https://www.threads.net/settings/account">threads.net/settings/account</a> dari perangkat yang sudah login.</li>
            <li>Buka <strong>Privacy</strong> → <strong>Apps and websites</strong>.</li>
            <li>Cari <strong>{{ \App\Support\CatalogueProfile::name() }}</strong> di daftar dan ketuk <strong>Remove</strong>.</li>
        </ol>
        <p>
            Pencabutan akses mencegah kami mempublikasikan posting ke akun Anda di masa depan, tetapi tidak menghapus record yang sudah kami simpan. Untuk juga menghapus record tersebut, ikuti alur permintaan via WhatsApp di atas.
        </p>
    </article>
@endsection
