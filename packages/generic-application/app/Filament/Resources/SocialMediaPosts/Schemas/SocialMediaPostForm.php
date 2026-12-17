<?php

namespace App\Filament\Resources\SocialMediaPosts\Schemas;

use App\Models\Property;
use App\Models\SocialMedia;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class SocialMediaPostForm
{
    public static function configure(Schema $schema): Schema
    {
        // Get all social media platforms to pre-populate the repeater.
        // Build a {id => wajib} lookup so the link field can decide whether
        // it's required for each platform without re-querying the DB.
        $socialMediaPlatforms = SocialMedia::all();
        $wajibById = $socialMediaPlatforms->mapWithKeys(
            fn ($p) => [(int) $p->id => (bool) $p->wajib],
        )->all();
        
        return $schema
            ->components([
                Select::make('property_id')
                    ->relationship('property', 'title')
                    ->required()
                    ->searchable()
                    ->preload()
                    ->default(fn() => request('property_id'))
                    ->disabled(fn() => request()->has('property_id'))
                    ->suffixAction(
                        Action::make('viewProperty')
                            ->label('Lihat Detail Property')
                            ->icon('heroicon-o-eye')
                            ->url(fn ($get) => 
                                $get('property_id') 
                                    ? \App\Filament\Resources\Properties\PropertyResource::getUrl('view', ['record' => Property::query()->find($get('property_id'))])
                                    : '#'
                            )
                            ->hidden(fn ($get) => !$get('property_id'))
                            ->openUrlInNewTab()
                    ),
                
                Repeater::make('social_media_links')
                    ->schema([
                        Select::make('social_media_id')
                            ->label('Platform')
                            ->options($socialMediaPlatforms->pluck('name', 'id'))
                            ->required()
                            ->searchable()
                            ->disabled()
                            ->dehydrated(),
                        TextInput::make('link')
                            ->label(fn ($get) => ($wajibById[(int) $get('social_media_id')] ?? true)
                                ? 'Post Link (Wajib)'
                                : 'Post Link (opsional/tidak wajib)')
                            ->url()
                            // Link is required only when the platform has
                            // wajib=true. Platforms with wajib=false get an
                            // optional link so operators can skip channels
                            // that aren't relevant for a given property.
                            ->required(fn ($get) => $wajibById[(int) $get('social_media_id')] ?? true)
                            ->columnSpanFull(),
                    ])
                    ->default($socialMediaPlatforms->map(fn($platform) => [
                        'social_media_id' => $platform->id,
                        'link' => ''
                    ]))
                    ->columns(1)
                    ->columnSpanFull()
                    ->disableItemCreation()
                    ->disableItemDeletion(true)
                    ->grid(2),
                
                CheckboxList::make('posting_checklist')
                    ->label('Checklist Posting')
                    ->helperText('Hanya checklist Facebook Marketplace yang wajib dicentang. Sisanya opsional.')
                    ->columnSpanFull()
                    ->options([
                        'marketplace_post' => 'Saya sudah membuat Postingan di Facebook marketplace dengan nama yang benar (Contoh: Tanah 1 Are di Dukuh Sari) (Wajib)',
                        'shared_marketplace' => 'Saya sudah share postingan FB marketplace ke 20 groups (Wajib)',
                        'shared_facebook_groups' => 'Saya sudah share Reels Facebook ke semua group (20 groups) (opsional)',
                        'shared_reels_stories' => 'Saya sudah share video reels ke story IG dan FB (opsional)',
                        'shared_tiktok_story' => 'Saya sudah share video TikTok ke story TikTok (opsional)',
                    ])
                    ->gridDirection('row')
                    ->columns(1)
                    ->required()
                    ->rule(function () {
                        // Issue #356: the sosmed role posting admin properties only
                        // posts to Facebook Marketplace, so only the two marketplace
                        // checklist items are mandatory; the rest are optional.
                        return function (string $attribute, $value, $fail) {
                            $requiredItems = ['marketplace_post', 'shared_marketplace'];
                            $missing = array_diff($requiredItems, (array) $value);
                            if (! empty($missing)) {
                                $fail('Checklist Facebook Marketplace (buat postingan & share ke grup) wajib dicentang sebelum melanjutkan.');
                            }
                        };
                    })
                    ->afterStateHydrated(function (CheckboxList $component) {
                        // Don't persist the checklist state
                        $component->state([]);
                    })
                    ->dehydrated(false), // This prevents the field from being saved to the database
            ]);
    }
}
