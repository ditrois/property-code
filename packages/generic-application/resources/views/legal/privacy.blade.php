@php
    $eyebrow  = 'Legal';
    $heading  = 'Privacy Policy';
    $effective = '16 May 2026';
@endphp

@extends('legal._layout', compact('eyebrow', 'heading', 'effective'))

@section('title', 'Privacy Policy — ' . \App\Support\CatalogueProfile::name())
@section('description', 'How ' . \App\Support\CatalogueProfile::name() . ' collects, uses, stores, and protects user data, including data accessed via the Threads API.')
@section('robots', 'index, follow')

@section('legal-content')
    <article class="legal-prose">
        {{-- ============== ENGLISH ============== --}}
        <a id="en" class="lang-anchor"></a>
        <h2>1. Who we are</h2>
        <p>
            This Privacy Policy explains how <strong>{{ \App\Support\CatalogueProfile::name() }}</strong> (operated by Ditrois,
            registered in the Republic of Indonesia; \"we\", \"us\", \"our\") collects, uses, stores, and
            protects information when you use our website at
            <a href="{{ url('/') }}">{{ url('/') }}</a> and the associated social-media integrations
            we operate on your behalf, including the Threads API (Meta Platforms, Inc.).
        </p>

        <h2>2. What information we collect</h2>
        <h3>2.1 Information you provide directly</h3>
        <ul>
            <li>Contact information you submit through WhatsApp or our property inquiry forms (name, phone number, email, intended budget, location interest).</li>
            <li>Property listing details supplied by property listers and agents who operate inside our admin dashboard (titles, photos, prices, location, owner contact).</li>
        </ul>

        <h3>2.2 Information from connected accounts (Threads API, Meta)</h3>
        <p>When an account owner connects a Threads account to our platform we receive, via the official Threads Graph API:</p>
        <ul>
            <li>Threads user ID and username.</li>
            <li>An access token granting the scopes <code>threads_basic</code> and <code>threads_content_publish</code>.</li>
            <li>Metadata of posts we create on the account's behalf (post ID, timestamp, URL).</li>
        </ul>
        <p>
            <strong>We do not collect</strong> direct messages, follower lists, contact lists, location data, or any content posted by other users to your Threads account.
        </p>

        <h3>2.3 Information collected automatically</h3>
        <ul>
            <li>Standard server logs (IP address, user-agent, requested URL, timestamp) retained for up to 30 days for security and abuse prevention.</li>
            <li>Aggregated, non-identifying analytics about page views and feature usage.</li>
        </ul>

        <h2>3. How we use the information</h2>
        <ul>
            <li>To display property listings and let visitors contact our agents.</li>
            <li>To publish property listings on connected social-media accounts (Threads, X, TikTok) on the account owner's behalf and only with their authorisation.</li>
            <li>To respond to inquiries you send to us via WhatsApp or our forms.</li>
            <li>To detect, prevent, and investigate fraud, abuse, or technical errors.</li>
        </ul>
        <p>
            <strong>We do not sell your personal data to any third party.</strong> We do not use the data we obtain via the Threads API for advertising targeting, profiling, or any purpose other than publishing posts you have asked us to publish.
        </p>

        <h2>4. How we share information</h2>
        <p>We share information only with:</p>
        <ul>
            <li><strong>Infrastructure providers</strong> we use to operate the service: Laravel Cloud (hosting), Amazon Web Services (S3 for media files), and Meta Platforms (Threads API delivery).</li>
            <li><strong>Authorities</strong>, when required by Indonesian law, valid legal process, or to protect our rights and the safety of others.</li>
        </ul>

        <h2>5. How long we keep it</h2>
        <ul>
            <li>Threads access tokens: until you revoke our access in Threads.net settings, your account is removed from our dashboard, or the token expires and you do not re-authorise.</li>
            <li>Post metadata (post ID, URL, timestamp): for as long as the underlying property listing exists in our system, plus 12 months for audit purposes.</li>
            <li>Inquiry contact data: up to 24 months after last interaction, then deleted or anonymised.</li>
            <li>Server logs: 30 days.</li>
        </ul>

        <h2>6. Your rights</h2>
        <p>You have the right to:</p>
        <ul>
            <li>Request a copy of the personal data we hold about you.</li>
            <li>Request correction of inaccurate data.</li>
            <li>Request deletion of your personal data (see Section 7).</li>
            <li>Withdraw your authorisation to post on your Threads account at any time, either inside Threads.net (Settings → Privacy → Apps) or by contacting us.</li>
        </ul>

        <h2>7. Data deletion</h2>
        <p>
            To request deletion of your data — including any Threads connection and stored access tokens — follow our data deletion instructions and include the email address or Threads username associated with your data. We will confirm the deletion within 30 days. Full instructions are also published at
            <a href="{{ route('legal.data-deletion') }}">{{ route('legal.data-deletion') }}</a>.
        </p>

        <h2>8. Security</h2>
        <p>
            Access tokens and credentials are stored encrypted at rest in our managed database. Connections between our app, Meta's servers, and your browser use TLS. We restrict internal access to credentials to staff who require it to operate the service.
        </p>

        <h2>9. Children</h2>
        <p>
            Our service is not directed at children under 13 and we do not knowingly collect data from anyone under 13. If you believe we have done so, please contact us and we will delete the data.
        </p>

        <h2>10. Changes to this policy</h2>
        <p>
            We may update this Privacy Policy from time to time. Material changes will be highlighted at the top of this page and the \"Effective\" date above will be revised.
        </p>

        <h2>11. Contact</h2>
        <p>
            {{ \App\Support\CatalogueProfile::name() }} (Ditrois)<br>
            WhatsApp: @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())<a href="{{ $catalogueContact }}">WhatsApp</a>@else {{ \App\Support\CatalogueProfile::name() }} @endif<br>
            Address for legal notices: Bali, Republic of Indonesia.
        </p>

        <hr class="lang-divider">

        {{-- ============== BAHASA INDONESIA ============== --}}
        <a id="id" class="lang-anchor"></a>
        <h2>1. Tentang Kami</h2>
        <p>
            Kebijakan Privasi ini menjelaskan bagaimana <strong>{{ \App\Support\CatalogueProfile::name() }}</strong> (dioperasikan oleh
            Ditrois, berdomisili di Republik Indonesia; \"kami\") mengumpulkan, menggunakan, menyimpan, dan
            melindungi informasi saat Anda menggunakan situs kami di
            <a href="{{ url('/') }}">{{ url('/') }}</a> serta integrasi media sosial yang kami jalankan
            atas nama Anda, termasuk Threads API (Meta Platforms, Inc.).
        </p>

        <h2>2. Informasi yang Kami Kumpulkan</h2>
        <h3>2.1 Informasi yang Anda berikan langsung</h3>
        <ul>
            <li>Informasi kontak yang Anda kirim melalui WhatsApp atau formulir tanya properti (nama, nomor telepon, email, budget, lokasi yang diminati).</li>
            <li>Detail listing properti yang dimasukkan oleh property lister/agen di dashboard admin (judul, foto, harga, lokasi, kontak pemilik).</li>
        </ul>

        <h3>2.2 Informasi dari akun terhubung (Threads API, Meta)</h3>
        <p>Ketika pemilik akun menghubungkan akun Threads ke platform kami, kami menerima melalui Threads Graph API resmi:</p>
        <ul>
            <li>Threads user ID dan username.</li>
            <li>Access token dengan scope <code>threads_basic</code> dan <code>threads_content_publish</code>.</li>
            <li>Metadata postingan yang kami buat atas nama akun tersebut (post ID, waktu, URL).</li>
        </ul>
        <p>
            <strong>Kami tidak mengumpulkan</strong> direct message, daftar follower, daftar kontak, data lokasi, atau konten yang diposting oleh pengguna lain ke akun Threads Anda.
        </p>

        <h3>2.3 Informasi yang dikumpulkan otomatis</h3>
        <ul>
            <li>Log server standar (alamat IP, user-agent, URL yang diminta, timestamp), disimpan maksimal 30 hari untuk keperluan keamanan dan pencegahan penyalahgunaan.</li>
            <li>Analitik agregat yang tidak mengidentifikasi individu, tentang jumlah pengunjung halaman dan penggunaan fitur.</li>
        </ul>

        <h2>3. Bagaimana Informasi Digunakan</h2>
        <ul>
            <li>Untuk menampilkan listing properti dan memungkinkan pengunjung menghubungi agen kami.</li>
            <li>Untuk mempublikasikan listing properti ke akun media sosial yang terhubung (Threads, X, TikTok) atas nama pemilik akun dan hanya dengan otorisasi pemilik.</li>
            <li>Untuk membalas pertanyaan yang Anda kirim via WhatsApp atau formulir.</li>
            <li>Untuk mendeteksi, mencegah, dan menyelidiki penipuan, penyalahgunaan, atau kesalahan teknis.</li>
        </ul>
        <p>
            <strong>Kami tidak menjual data pribadi Anda ke pihak ketiga manapun.</strong> Data yang kami dapatkan melalui Threads API tidak digunakan untuk targeting iklan, profiling, atau tujuan lain selain mempublikasikan postingan yang Anda minta untuk dipublikasikan.
        </p>

        <h2>4. Bagaimana Informasi Dibagikan</h2>
        <p>Kami hanya membagikan informasi dengan:</p>
        <ul>
            <li><strong>Penyedia infrastruktur</strong> yang kami pakai untuk menjalankan layanan: Laravel Cloud (hosting), Amazon Web Services (S3 untuk media), dan Meta Platforms (pengiriman via Threads API).</li>
            <li><strong>Pihak berwenang</strong>, jika diwajibkan oleh hukum Indonesia, proses hukum yang sah, atau untuk melindungi hak kami dan keselamatan pihak lain.</li>
        </ul>

        <h2>5. Lama Penyimpanan</h2>
        <ul>
            <li>Access token Threads: sampai Anda mencabut akses kami di pengaturan Threads.net, akun Anda dihapus dari dashboard kami, atau token kedaluwarsa dan Anda tidak melakukan otorisasi ulang.</li>
            <li>Metadata posting (post ID, URL, waktu): selama listing properti terkait masih ada di sistem, ditambah 12 bulan untuk keperluan audit.</li>
            <li>Data kontak dari inquiry: maksimal 24 bulan sejak interaksi terakhir, kemudian dihapus atau dianonimkan.</li>
            <li>Log server: 30 hari.</li>
        </ul>

        <h2>6. Hak Anda</h2>
        <p>Anda berhak untuk:</p>
        <ul>
            <li>Meminta salinan data pribadi yang kami simpan tentang Anda.</li>
            <li>Meminta koreksi data yang tidak akurat.</li>
            <li>Meminta penghapusan data pribadi Anda (lihat Bagian 7).</li>
            <li>Mencabut otorisasi posting ke akun Threads Anda kapan saja, baik dari Threads.net (Settings → Privacy → Apps) maupun dengan menghubungi kami.</li>
        </ul>

        <h2>7. Penghapusan Data</h2>
        <p>
            Untuk meminta penghapusan data Anda — termasuk koneksi Threads dan access token yang kami simpan — ikuti petunjuk penghapusan data dan sertakan email atau username Threads yang terkait. Kami akan mengonfirmasi penghapusan dalam 30 hari. Petunjuk lengkap juga tersedia di
            <a href="{{ route('legal.data-deletion') }}">{{ route('legal.data-deletion') }}</a>.
        </p>

        <h2>8. Keamanan</h2>
        <p>
            Access token dan kredensial disimpan dalam keadaan terenkripsi di database terkelola kami. Koneksi antara aplikasi kami, server Meta, dan browser Anda menggunakan TLS. Akses internal ke kredensial dibatasi hanya untuk staf yang membutuhkannya untuk operasional layanan.
        </p>

        <h2>9. Anak-anak</h2>
        <p>
            Layanan kami tidak ditujukan untuk anak di bawah 13 tahun dan kami tidak secara sengaja mengumpulkan data dari pengguna di bawah 13 tahun. Jika Anda meyakini hal ini terjadi, mohon hubungi kami dan kami akan menghapus datanya.
        </p>

        <h2>10. Perubahan Kebijakan</h2>
        <p>
            Kami dapat memperbarui Kebijakan Privasi ini dari waktu ke waktu. Perubahan material akan ditandai di bagian atas halaman dan tanggal \"Berlaku sejak\" di atas akan diperbarui.
        </p>

        <h2>11. Kontak</h2>
        <p>
            {{ \App\Support\CatalogueProfile::name() }} (Ditrois)<br>
            WhatsApp: @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())<a href="{{ $catalogueContact }}">WhatsApp</a>@else {{ \App\Support\CatalogueProfile::name() }} @endif<br>
            Alamat untuk pemberitahuan hukum: Bali, Republik Indonesia.
        </p>
    </article>
@endsection
