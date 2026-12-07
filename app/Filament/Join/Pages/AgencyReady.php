<?php

namespace App\Filament\Join\Pages;

use App\Models\Tenant;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Shown once after sign-up (signed link, valid one hour): the agency's own address and where to sign in.
 */
class AgencyReady extends SimplePage
{
    public string $agencyName = '';

    public string $agencyUrl = '';

    public function mount(): void
    {
        $tenant = Tenant::query()->where('slug', (string) request()->query('agency'))->firstOrFail();
        $port = request()->getPort();

        $this->agencyName = $tenant->name;
        $this->agencyUrl = request()->getScheme().'://'.$tenant->slug.'.'.config('platform.base_domain').(in_array($port, [80, 443], true) ? '' : ':'.$port);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Your workspace is ready');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(__(':agency is set up.', ['agency' => $this->agencyName]))
                ->description(__('Your address is :url. Sign in there with the email and password you just chose.', ['url' => $this->agencyUrl]))
                ->success(),
            Text::make(new HtmlString('<a class="fi-link" style="font-weight:600;color:#006876" href="'.e($this->agencyUrl.'/crm/login').'">'.e(__('Go to my workspace')).' →</a>')),
        ]);
    }
}
