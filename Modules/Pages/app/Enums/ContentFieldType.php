<?php

namespace Modules\Pages\Enums;

enum ContentFieldType: string
{
    case Text = 'text';
    case RichText = 'rich-text';
    case Media = 'media';
}
