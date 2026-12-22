<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Document;

enum DocumentBlockType: string
{
    case Paragraph = 'paragraph';
    case Heading = 'heading';
    case BulletList = 'bullet_list';
    case NumberedList = 'numbered_list';
    case Table = 'table';
}
