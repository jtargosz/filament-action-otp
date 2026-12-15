<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Jtargosz\FilamentActionOtp\RequiresOtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;

class PostResource extends Resource
{
    use RequiresOtpConfirmation;

    protected static ?string $model = Post::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
        ];
    }
}
