<?php

use Devletes\FilamentPinnableNavigation\Livewire\PageNavigationPin;
use Devletes\FilamentPinnableNavigation\Livewire\PinnableSidebar;
use Devletes\FilamentPinnableNavigation\PinnableNavigationPlugin;
use Devletes\FilamentPinnableNavigation\Support\Navigation\NavigationKeyResolver;
use Devletes\FilamentPinnableNavigation\Support\Navigation\PanelNavigationBuilder;
use Devletes\FilamentPinnableNavigation\Tests\Fixtures\Filament\Pages\NavigationGroupedPage;
use Devletes\FilamentPinnableNavigation\Tests\Support\CreatesNavigationTestTables;
use Devletes\FilamentPinnableNavigation\Tests\Support\FilamentNavigationTestPanelFactory;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Livewire\Livewire;
use Workbench\App\Models\User;

uses(CreatesNavigationTestTables::class);

beforeEach(function (): void {
    config()->set('pinnable-navigation.database_enabled', true);
    $this->setUpNavigationTables();
});

it('toggles pins for the current panel', function (): void {
    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $panel = FilamentNavigationTestPanelFactory::make('admin-test')
        ->userMenu(false)
        ->databaseNotifications(false)
        ->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    $navigationKey = app(NavigationKeyResolver::class)->forPage(NavigationGroupedPage::class);
    $sidebar = app(PinnableSidebar::class);

    $sidebar->togglePin($navigationKey);

    $this->assertDatabaseHas('pinned_navigation_items', [
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->getKey(),
        'panel_id' => 'admin-test',
        'navigation_key' => $navigationKey,
    ]);

    $navigation = app(PanelNavigationBuilder::class)->build($panel, $user);

    expect($navigation[1]->getLabel())->toBe('Pinned');
    expect($navigation[1]->getItems())->toHaveCount(1);

    $sidebar->togglePin($navigationKey);

    $this->assertDatabaseMissing('pinned_navigation_items', [
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->getKey(),
        'panel_id' => 'admin-test',
        'navigation_key' => $navigationKey,
    ]);
});

it('keeps pin state isolated per panel', function (): void {
    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $navigationKey = app(NavigationKeyResolver::class)->forPage(NavigationGroupedPage::class);

    $adminPanel = FilamentNavigationTestPanelFactory::make('admin-test')->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($adminPanel);
    $this->actingAs($user);

    app(PinnableSidebar::class)->togglePin($navigationKey);

    $employeePanel = FilamentNavigationTestPanelFactory::make('employee-test')->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($employeePanel);

    expect(app(PanelNavigationBuilder::class)->build($employeePanel, $user))
        ->sequence(
            fn ($group) => $group->label->toBeNull(),
            fn ($group) => $group->label->not->toBe('Pinned'),
        );
});

it('does not render pin localstorage metadata in database mode', function (): void {
    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $panel = FilamentNavigationTestPanelFactory::make('admin-test')
        ->userMenu(false)
        ->databaseNotifications(false)
        ->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    $sidebarHtml = Livewire::test(PinnableSidebar::class)->html();

    Livewire::test(PageNavigationPin::class)
        ->assertSet('usesDatabase', true)
        ->assertSet('localStorageKey', null);

    expect($sidebarHtml)->toContain('data-persistence-mode="database"')
        ->toContain('const managedGroups = accordionGroups.includes(this.label)')
        ->not->toContain('data-localstorage-key=')
        ->not->toContain('data-localstorage-pinned-group="1"')
        ->not->toContain('data-localstorage-pin-button=');
});

it('renders only the cluster root in the main sidebar when cluster children exist', function (): void {
    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $panel = FilamentNavigationTestPanelFactory::makeWithCluster('admin-test')
        ->userMenu(false)
        ->databaseNotifications(false)
        ->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    $navigationKey = app(NavigationKeyResolver::class)->forPage(NavigationGroupedPage::class);
    app(PinnableSidebar::class)->togglePin($navigationKey);

    $sidebarHtml = Livewire::test(PinnableSidebar::class)->html();

    expect($sidebarHtml)->toContain('Settings')
        ->toContain('Pinned')
        ->not->toContain('Cluster Reports')
        ->not->toContain('Cluster Preferences');
});

it('renders the item button as a direct child of the sidebar item', function (bool $databaseEnabled): void {
    config()->set('pinnable-navigation.database_enabled', $databaseEnabled);

    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $panel = FilamentNavigationTestPanelFactory::make('admin-test')
        ->userMenu(false)
        ->databaseNotifications(false)
        ->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    $document = new DOMDocument;
    @$document->loadHTML(Livewire::test(PinnableSidebar::class)->html());
    $xpath = new DOMXPath($document);

    $hasClass = fn (string $class): string => "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    $buttons = '//a['.$hasClass('fi-sidebar-item-btn').']';
    $pins = '//li//button['.$hasClass('fi-sidebar-pin-btn').' and not(ancestor::div['.$hasClass('fi-sidebar-dropdown-item-row').'])]';

    expect($xpath->query($buttons)->length)->toBeGreaterThan(0)
        ->and($xpath->query($buttons.'[not(parent::li['.$hasClass('fi-sidebar-item').'])]')->length)->toBe(0)
        ->and($xpath->query($pins)->length)->toBeGreaterThan(0)
        ->and($xpath->query($pins.'[not(parent::li['.$hasClass('fi-sidebar-item-has-pin').'])]')->length)->toBe(0);
})->with([
    'database' => true,
    'local storage' => false,
]);

it('renders the parent and its children once when a child item is active', function (): void {
    $user = User::query()->create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
    ]);

    $panel = FilamentNavigationTestPanelFactory::make('admin-test')
        ->userMenu(false)
        ->databaseNotifications(false)
        ->navigationItems([
            NavigationItem::make('Parent')->group('Team')->icon('heroicon-o-home')->url('/parent'),
            NavigationItem::make('Active child')->group('Team')->parentItem('Parent')->url('/child')->isActiveWhen(fn (): bool => true),
            NavigationItem::make('Other child')->group('Team')->parentItem('Parent')->url('/other'),
        ])
        ->plugin(PinnableNavigationPlugin::make());
    Filament::setCurrentPanel($panel);
    $this->actingAs($user);

    $sidebarHtml = Livewire::test(PinnableSidebar::class)->html();

    expect(substr_count($sidebarHtml, 'fi-sidebar-sub-group-items'))->toBe(1)
        ->and(substr_count($sidebarHtml, 'href="/child"'))->toBe(1)
        ->and(substr_count($sidebarHtml, 'href="/other"'))->toBe(1);
});
