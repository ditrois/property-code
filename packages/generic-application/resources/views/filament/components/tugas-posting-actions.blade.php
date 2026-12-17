<div style="gap: 8px; margin-top: 4px;">
    <a href="{{ \App\Filament\Resources\SocialMediaPosts\SocialMediaPostResource::getUrl('create', ['property_id' => $record->id]) }}" 
       style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; font-size: 14px; font-weight: 500; background-color: oklch(0.857 0.17 134.555); border-radius: 8px; text-decoration: none; transition: background-color 0.2s;"
       onmouseover="this.style.backgroundColor='oklch(0.807 0.17 134.555)'" 
       onmouseout="this.style.backgroundColor='oklch(0.857 0.17 134.555)'">
        <svg style="width: 16px; height: 16px;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
        Buat Postingan
    </a>
    
    <a href="{{ \App\Filament\Resources\Properties\PropertyResource::getUrl('view', ['record' => $record]) }}" 
       target="_blank"
       style="display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; font-size: 14px; font-weight: 500; color: #374151; background-color: white; border: 1px solid #d1d5db; border-radius: 8px; text-decoration: none; transition: background-color 0.2s;"
       onmouseover="this.style.backgroundColor='#f9fafb'" 
       onmouseout="this.style.backgroundColor='white'">
        <svg style="width: 16px; height: 16px;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
        </svg>
        Lihat Property
    </a>
</div>
