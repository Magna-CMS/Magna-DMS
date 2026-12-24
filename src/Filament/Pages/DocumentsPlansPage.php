<?php

declare(strict_types=1);

namespace Magna\Dms\Filament\Pages;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Magna\Dms\Contracts\Entitlements;
use Magna\Dms\Entitlements\PlanAdmin;
use Magna\Dms\Models\QuotaGrant;
use Magna\Dms\Services\DmsSettings;
use Magna\Dms\Services\OpsReport;
use Magna\Dms\Support\ModelId;

/**
 * The owner's plan controls: the default plan every workspace falls back to, and
 * per-workspace grants. Everything saved here is a row in the database, so
 * granting a free quota never needs a deploy.
 */
class DocumentsPlansPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static string|\UnitEnum|null $navigationGroup = 'Magna DMS';

    protected static ?string $navigationLabel = 'Plans & grants';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Documents plans & grants';

    protected static ?string $slug = 'dms-plans';

    protected string $view = 'dms::filament.plans';

    /** @var array<string, mixed> */
    public array $plan = [];

    /** @var array<string, mixed> */
    public array $grant = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('dms.plans.manage') ?? false;
    }

    public function mount(): void
    {
        Gate::authorize('dms.plans.manage');

        $plan = app(DmsSettings::class)->defaultPlan();
        $plan['features'] = $plan['features'] ?? Entitlements::OPTIONAL_FEATURES;

        $this->formNamed('defaultPlanForm')->fill($plan);
        $this->formNamed('grantForm')->fill($this->blankGrant());
    }

    public function defaultPlanForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('plan')
            ->components([
                Section::make('Default plan')
                    ->description('What every workspace without its own grant gets. On by default; empty limits mean unlimited.')
                    ->schema([
                        Toggle::make('enabled')->label('Documents enabled for every workspace'),
                        TextInput::make('storage_mb')->label('Storage limit (MB)')->numeric()->minValue(0),
                        TextInput::make('files')->label('File limit')->numeric()->minValue(0),
                        $this->featuresField(),
                    ]),
            ]);
    }

    public function grantForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('grant')
            ->components([
                Section::make('Grant a workspace')
                    ->description('Overrides the default plan for one workspace. Saving again for the same workspace updates its grant.')
                    ->schema([
                        TextInput::make('workspace_id')->label('Workspace ID')->required()->maxLength(26),
                        Toggle::make('enabled')->label('Documents enabled')->default(true),
                        TextInput::make('storage_mb')->label('Storage limit (MB)')->numeric()->minValue(0),
                        TextInput::make('files')->label('File limit')->numeric()->minValue(0),
                        $this->featuresField(),
                        TextInput::make('note')->label('Note')->maxLength(500),
                    ]),
            ]);
    }

    public function saveDefaultPlan(): void
    {
        Gate::authorize('dms.plans.manage');

        $state = $this->formNamed('defaultPlanForm')->getState();

        app(PlanAdmin::class)->setDefaultPlan(
            (bool) ($state['enabled'] ?? false),
            $this->limit($state['storage_mb'] ?? null),
            $this->limit($state['files'] ?? null),
            $this->featuresFrom($state['features'] ?? null),
        );

        Notification::make()->title('Default plan saved')->success()->send();
    }

    public function saveGrant(): void
    {
        Gate::authorize('dms.plans.manage');

        $state = $this->formNamed('grantForm')->getState();
        $note = $state['note'] ?? null;
        $user = auth()->user();

        app(PlanAdmin::class)->grant(
            is_string($state['workspace_id'] ?? null) ? $state['workspace_id'] : '',
            (bool) ($state['enabled'] ?? true),
            $this->limit($state['storage_mb'] ?? null),
            $this->limit($state['files'] ?? null),
            is_string($note) && $note !== '' ? $note : null,
            $user instanceof Model ? ModelId::of($user) : null,
            $this->featuresFrom($state['features'] ?? null),
        );

        $this->formNamed('grantForm')->fill($this->blankGrant());

        Notification::make()->title('Grant saved')->success()->send();
    }

    public function revokeGrant(string $workspaceId): void
    {
        Gate::authorize('dms.plans.manage');

        app(PlanAdmin::class)->revoke($workspaceId);

        Notification::make()->title('Grant removed')->success()->send();
    }

    /** @return list<QuotaGrant> */
    public function grants(): array
    {
        return app(OpsReport::class)->grants();
    }

    private function formNamed(string $name): Schema
    {
        return $this->getSchema($name) ?? throw new \LogicException("Unknown form [{$name}].");
    }

    private function featuresField(): CheckboxList
    {
        return CheckboxList::make('features')
            ->label('Optional features')
            ->options([
                Entitlements::FEATURE_COMMENTS => 'Comments',
                Entitlements::FEATURE_SYNC => 'Sync',
                Entitlements::FEATURE_SHARED_WORKSPACES => 'Shared workspaces',
                Entitlements::FEATURE_FOLDER_GRANTS => 'Folder access grants',
            ])
            ->columns(2);
    }

    /** @return array<string, mixed> */
    private function blankGrant(): array
    {
        return ['enabled' => true, 'features' => Entitlements::OPTIONAL_FEATURES];
    }

    /**
     * Every box ticked is stored as null ("all", so features added later come
     * with the plan); anything less is stored as the explicit list.
     *
     * @return list<string>|null
     */
    private function featuresFrom(mixed $value): ?array
    {
        $chosen = array_values(array_filter(is_array($value) ? $value : [], 'is_string'));
        $known = array_values(array_intersect(Entitlements::OPTIONAL_FEATURES, $chosen));

        return count($known) === count(Entitlements::OPTIONAL_FEATURES) ? null : $known;
    }

    private function limit(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
