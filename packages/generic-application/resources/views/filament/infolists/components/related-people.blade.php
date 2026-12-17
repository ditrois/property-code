@php
    $record = $this->getRecord();
    $people = $record->people;
@endphp

@if($people->count() > 0)
    <div style="display: flex; flex-direction: column; gap: 1rem;">
        @foreach($people as $person)
            <div style="background-color: #ffffff; overflow: hidden; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); border-radius: 0.5rem; padding: 1rem; border: 1px solid #e5e7eb;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h3 style="margin: 0; font-size: 1.125rem; line-height: 1.75rem; font-weight: 500; color: #111827;">
                            {{ $person->name }} 
                            @if($person->category)
                                <span style="font-size: 0.875rem; color: #6b7280;">({{ $person->category }})</span>
                            @endif
                        </h3>
                        @if($person->company)
                            <p style="margin: 0.25rem 0 0; font-size: 0.875rem; color: #4b5563;">{{ $person->company }}</p>
                        @endif
                        @if($person->phone)
                            <p style="margin: 0.25rem 0 0; font-size: 0.875rem; color: #4b5563;">{{ $person->phone }}</p>
                        @endif
                    </div>
                    @if($person->whatsapp_number)
                        <a href="{{ 'https://wa.me/' . ltrim(preg_replace('/[^0-9]/', '', $person->whatsapp_number), '0') }}" 
                           target="_blank"
                           style="display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem; background-color: #16a34a; border: 1px solid transparent; border-radius: 0.375rem; color: white; font-size: 0.75rem; font-weight: 500; text-decoration: none; transition: background-color 0.2s ease-in-out;"
                           onmouseover="this.style.backgroundColor='#15803d'"
                           onmouseout="this.style.backgroundColor='#16a34a'">
                            <svg style="width: 1rem; height: 1rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                            </svg>
                            WhatsApp
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@else
    <p style="color: #6b7280; font-size: 0.875rem; margin: 0;">Tidak ada orang terkait.</p>
@endif