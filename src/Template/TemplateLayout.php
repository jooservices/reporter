<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

/**
 * What shape a PDF template draws. A paginated table and a free document are both PDF; the layout
 * says which of the two a template is, so the format id stays `pdf`.
 */
enum TemplateLayout: string
{
    case Document = 'document';
    case Table = 'table';
}
