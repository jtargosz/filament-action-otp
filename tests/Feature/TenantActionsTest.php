<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\EditProject;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\ListProjects;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\Project;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\TasksRelationManager;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\Team;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\TenantPanelProvider;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\TenantUser;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;

/**
 * Built-in Filament actions with requiresOtp() on the pages and relation
 * managers of a resource, in a panel with multi-tenancy.
 */
#[Group('panel')]
class TenantActionsTest extends PanelTestCase
{
    private Team $team;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::query()->create(['name' => 'Acme']);
        $this->project = $this->team->projects()->create(['name' => 'Alpha']);

        $this->user = TenantUser::query()->findOrFail($this->user->getKey());
        $this->actingAs($this->user);

        Filament::setCurrentPanel('app');
        Filament::setTenant($this->team);
        Filament::bootCurrentPanel();
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TenantPanelProvider::class];
    }

    public function test_the_delete_action_of_the_edit_page(): void
    {
        $page = Livewire::test(EditProject::class, ['record' => $this->project->getKey()])
            ->callAction('delete', ['otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($this->project);

        $page->setActionData(['otp_code' => self::CODE])->callMountedAction();

        $this->assertModelMissing($this->project);
    }

    public function test_the_create_action_keeps_the_form_of_the_resource(): void
    {
        $page = Livewire::test(ListProjects::class)
            ->callAction('create', ['name' => 'Beta', 'otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        $this->assertDatabaseCount('projects', 1);

        $page->setActionData(['name' => 'Beta', 'otp_code' => self::CODE])->callMountedAction();

        $this->assertDatabaseHas('projects', ['name' => 'Beta', 'team_id' => $this->team->getKey()]);
    }

    public function test_the_replicate_action(): void
    {
        Livewire::test(ListProjects::class)
            ->callAction(TestAction::make('replicate')->table($this->project), ['otp_code' => self::CODE])
            ->assertHasNoActionErrors();

        $this->assertDatabaseCount('projects', 2);
    }

    public function test_the_actions_of_a_relation_manager(): void
    {
        $tasks = fn () => Livewire::test(TasksRelationManager::class, [
            'ownerRecord' => $this->project,
            'pageClass' => EditProject::class,
        ]);

        $tasks()->callAction(TestAction::make('create')->table(), ['title' => 'Write', 'otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        $this->assertDatabaseCount('tasks', 0);

        $tasks()->callAction(TestAction::make('create')->table(), ['title' => 'Write', 'otp_code' => self::CODE]);
        $task = $this->project->tasks()->sole();

        $tasks()->callAction(TestAction::make('edit')->table($task), ['title' => 'Rewrite', 'otp_code' => self::CODE]);
        $this->assertSame('Rewrite', $task->refresh()->getAttribute('title'));

        $tasks()->callAction(TestAction::make('delete')->table($task), ['otp_code' => self::CODE]);
        $this->assertModelMissing($task);
    }

    public function test_the_import_action(): void
    {
        Bus::fake();
        Storage::fake('local');

        $page = Livewire::test(ListProjects::class)
            ->mountAction('import')
            ->setActionData(['file' => UploadedFile::fake()->createWithContent('projects.csv', "name\nBeta\nGamma\n")])
            ->setActionData(['columnMap' => ['name' => 'name'], 'otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code']);

        $this->assertDatabaseCount('imports', 0);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('imports', ['total_rows' => 2, 'user_id' => $this->user->getKey()]);
        Bus::assertBatchCount(1);
    }
}
