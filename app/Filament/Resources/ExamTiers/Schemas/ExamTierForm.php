<?php

namespace App\Filament\Resources\ExamTiers\Schemas;

use App\Models\BankAccount;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExamTierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tier')
                    ->columns(2)
                    ->components([
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('sort_order')->numeric()->default(0),
                        Toggle::make('is_active')->default(true)->label('Active (shown to applicants)'),
                        Select::make('membershipTiers')
                            ->relationship('membershipTiers', 'name')
                            ->multiple()
                            ->preload()
                            ->label('Available to membership tiers')
                            ->helperText('Applicants only see this exam tier when applying for one of the selected membership tiers. Leave empty to offer it to every membership tier.')
                            ->columnSpanFull(),
                        Textarea::make('description')->rows(3)->columnSpanFull(),
                    ]),
                Section::make('Exams in this tier')
                    ->description('Applicants see these exams and their costs when choosing the tier. Exams are display-only — no payment is collected for them.')
                    ->components([
                        Repeater::make('exams')
                            ->relationship('exams')
                            ->orderColumn('sort_order')
                            ->schema([
                                TextInput::make('name')->required()->maxLength(255),
                                TextInput::make('code')->maxLength(50),
                                Select::make('currency')
                                    ->options(['NGN' => 'NGN'])
                                    ->default('NGN')
                                    ->required(),
                                TextInput::make('cost')->numeric()->minValue(0)->prefix('₦')->required(),
                                Toggle::make('is_active')->default(true),
                                Textarea::make('description')->rows(2)->columnSpanFull(),
                                Repeater::make('prices')
                                    ->label('Additional currency prices')
                                    ->relationship('prices')
                                    ->schema([
                                        Select::make('currency')
                                            ->options(fn () => BankAccount::query()->pluck('currency', 'currency'))
                                            ->required()
                                            ->distinct(),
                                        TextInput::make('cost')->numeric()->minValue(0)->required(),
                                    ])
                                    ->columns(2)
                                    ->addActionLabel('Add currency price')
                                    ->columnSpanFull(),
                            ])
                            ->columns(3)
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->collapsible()
                            ->addActionLabel('Add exam')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
