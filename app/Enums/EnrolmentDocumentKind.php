<?php

namespace App\Enums;

enum EnrolmentDocumentKind: string
{
    case ActeNaissance = 'acte_naissance';
    case Bulletin = 'bulletin';
    case Photo = 'photo';

    public function label(): string
    {
        return match ($this) {
            self::ActeNaissance => 'Extrait d\'acte de naissance',
            self::Bulletin => 'Dernier bulletin',
            self::Photo => "Photo d'identité",
        };
    }
}
