<?php

namespace Atwx\Flow\Tests\Model;

use Atwx\Flow\Config\ConfigImporter;
use Atwx\Flow\Controller\CommentSubController;
use Atwx\Flow\Controller\FollowUpController;
use Atwx\Flow\Model\Comment;
use Atwx\Flow\Model\CommentReference;
use Atwx\Flow\Model\CommentType;
use Atwx\Flow\Model\Task;
use Atwx\Flow\Tests\Stubs\TestCourse;
use Atwx\Flow\Tests\Stubs\TestCourseController;
use Atwx\Flow\Tests\Stubs\TestParticipant;
use Atwx\Flow\Tests\Stubs\TestParticipantController;
use Atwx\SilverstripeFrontdeskKit\Catalog\Catalogs;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Control\Session;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\SecurityToken;

class CommentStreamFeaturesTest extends SapphireTest
{
    protected $usesDatabase = true;

    /**
     * @var array<int, class-string<DataObject>>
     */
    protected static $extra_dataobjects = [
        TestCourse::class,
        TestParticipant::class,
    ];

    private Member $olga;

    private TestParticipant $ruth;

    protected function setUp(): void
    {
        parent::setUp();
        i18n::set_locale('de_DE');
        ConfigImporter::create()->importFile(__DIR__ . '/../Config/config.yml');
        $this->olga = Member::create(['Email' => 'olga@example.com', 'FirstName' => 'Olga', 'Surname' => 'Ost']);
        $this->olga->write();
        $group = Group::get()->find('Code', 'organisers');
        $this->assertNotNull($group);
        $this->olga->Groups()->add($group);
        Permission::grant($group->ID, TestCourseController::singleton()->getPermissionCode('EDIT'));
        Permission::grant($group->ID, TestParticipantController::singleton()->getPermissionCode('EDIT'));
        Permission::grant($group->ID, FollowUpController::singleton()->getPermissionCode('EDIT'));
        $this->logInAs($this->olga);
        Config::modify()->set(CommentSubController::class, 'display', 'stream');
        Catalogs::singleton()->sync(Comment::TYPE_CATALOG, [
            'memo' => ['Title' => 'Memo', 'IsDefault' => true],
            'phone' => ['Title' => 'Telefonat', 'Icon' => 'phone'],
        ]);
        $course = TestCourse::create(['Title' => 'Kurs']);
        $course->write();
        $this->ruth = TestParticipant::create(['Name' => 'Ruth', 'CourseID' => $course->ID]);
        $this->ruth->write();
        TestParticipant::$referenceTargets = [];
    }

    protected function tearDown(): void
    {
        TestParticipant::$referenceTargets = [];
        DBDatetime::clear_mock_now();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function comment(array $data): Comment
    {
        $comment = Comment::create(array_merge([
            'RecordClass' => TestParticipant::class,
            'RecordID' => $this->ruth->ID,
        ], $data));
        $comment->write();
        return $comment;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function task(array $data): Task
    {
        $task = Task::create(array_merge([
            'RecordClass' => TestParticipant::class,
            'RecordID' => $this->ruth->ID,
        ], $data));
        $task->write();
        return $task;
    }

    /**
     * @param array<string, string> $get
     * @param array<string, mixed> $post
     * @param array<string, string> $params
     */
    private function sub(
        array $get = [],
        string $method = 'GET',
        array $post = [],
        array $params = []
    ): CommentSubController {
        $parent = TestParticipantController::create();
        $request = new HTTPRequest($method, 'test-participants/comments/' . $this->ruth->ID, $get, $post);
        $request->addHeader('HX-Request', 'true');
        $request->setSession(new Session([]));
        $request->setRouteParams($params);
        $parent->setRequest($request);
        $sub = CommentSubController::create()->setParentContext($parent, (int) $this->ruth->ID);
        $sub->setRequest($request);
        return $sub;
    }

    /**
     * @param array<string, string> $get
     */
    private function html(array $get = []): string
    {
        $sub = $this->sub($get);
        $response = $sub->index($sub->getRequest());
        $this->assertInstanceOf(HTTPResponse::class, $response);
        return (string) $response->getBody();
    }

    private function phoneType(): CommentType
    {
        $type = Catalogs::singleton()->byCode(Comment::TYPE_CATALOG, 'phone');
        $this->assertInstanceOf(CommentType::class, $type);
        return $type;
    }

    public function testTaskAreaByKindAndDoneTasks(): void
    {
        // The due dates are shown without a year while they are in the current year
        DBDatetime::set_mock_now('2026-11-15 09:00:00');
        $todo = $this->task(['Kind' => Task::TODO, 'Text' => 'Zeugnis anfordern', 'DueDate' => '2026-11-20',
            'MemberID' => $this->olga->ID]);
        $appointment = $this->task(['Kind' => Task::APPOINTMENT, 'Text' => 'Interview', 'DueDate' => '2026-11-28',
            'DueTime' => '10:00']);
        $memo = $this->comment(['Text' => 'Mutter angerufen']);
        $this->task(['Kind' => Task::TODO, 'Text' => 'Bogen senden', 'IsDone' => true]);

        $sub = $this->sub();
        $groups = $sub->TaskGroups();
        $this->assertSame(['todo', 'appointment'], $groups->column('Kind'), 'only kinds with tasks, in order');
        $this->assertSame(['To-Dos', 'Termine'], $groups->column('Title'));
        $this->assertSame([$todo->ID], $groups->first()->Items->column('ID'), 'done ones hidden');
        $this->assertSame('OO', $todo->getMemberInitials());
        $this->assertSame([$memo->ID], $sub->Items()->column('ID'), 'tasks are no comments');
        $this->assertSame(2, $this->sub(['tasksdone' => '1'])->TaskGroups()->first()->Items->count());
        $this->assertSame(['To-Do', 'Wiedervorlage', 'Termin'], $sub->TaskAddLinks()->column('Title'));

        $html = $this->html();
        $this->assertStringContainsString('To-Dos (1)', $html);
        $this->assertStringContainsString('Termine (1)', $html);
        $this->assertStringContainsString('28.11. 10:00', $html);
        $this->assertStringContainsString('1 erledigte einblenden', $html);
        $this->assertStringContainsString('comments/' . $this->ruth->ID . '/toggletask/' . $todo->ID, $html);
        $this->assertStringContainsString('tasks/' . $this->ruth->ID . '/add?Kind=followup', $html);
        $this->assertLessThan(strpos($html, 'Mutter angerufen'), strpos($html, 'Zeugnis anfordern'), 'tasks above');
    }

    public function testToggleTaskNeedsTokenAndReturnsTheStream(): void
    {
        $todo = $this->task(['Kind' => Task::TODO, 'Text' => 'Anrufen']);
        $other = TestParticipant::create(['Name' => 'Paul', 'CourseID' => $this->ruth->CourseID]);
        $other->write();
        $foreign = Task::create(['RecordClass' => TestParticipant::class, 'RecordID' => $other->ID,
            'Kind' => Task::TODO, 'Text' => 'Fremd']);
        $foreign->write();
        SecurityToken::enable();
        try {
            $sub = $this->sub([], 'POST', [], ['ID' => (string) $todo->ID]);
            $this->assertSame(400, $this->statusOf(fn () => $sub->toggletask($sub->getRequest())));
            $post = ['SecurityID' => SecurityToken::inst()->getValue()];
            $sub = $this->sub([], 'POST', $post, ['ID' => (string) $foreign->ID]);
            $this->assertSame(404, $this->statusOf(fn () => $sub->toggletask($sub->getRequest())), 'other record');
            $sub = $this->sub([], 'POST', $post, ['ID' => (string) $todo->ID]);
            $html = (string) $sub->toggletask($sub->getRequest())->getBody();
        } finally {
            SecurityToken::disable();
        }
        $todo = Task::get()->byID($todo->ID);
        $this->assertTrue((bool) $todo->IsDone);
        $this->assertSame($this->olga->ID, (int) $todo->DoneByID);
        $this->assertStringContainsString('Keine offenen Aufgaben.', $html);
    }

    public function testArchivePinAndArchiveSelected(): void
    {
        $a = $this->comment(['Text' => 'Alpha']);
        $b = $this->comment(['Text' => 'Beta']);
        $c = $this->comment(['Text' => 'Gamma']);
        SecurityToken::enable();
        try {
            $post = ['SecurityID' => SecurityToken::inst()->getValue()];
            $sub = $this->sub([], 'POST', $post, ['ID' => (string) $a->ID]);
            $html = (string) $sub->togglearchive($sub->getRequest())->getBody();
            $this->assertStringNotContainsString('Alpha', $html, 'archived: hidden');
            $this->assertStringContainsString('1 archivierte einblenden', $html);
            $sub = $this->sub([], 'POST', $post, ['ID' => (string) $c->ID]);
            $sub->togglepin($sub->getRequest());
            $sub = $this->sub([], 'POST', $post + ['ids' => [$b->ID, $c->ID]]);
            $this->assertStringContainsString(
                '2 Kommentare archiviert.',
                (string) $sub->archiveselected($sub->getRequest())->getBody()
            );
        } finally {
            SecurityToken::disable();
        }
        $this->assertTrue((bool) Comment::get()->byID($c->ID)?->Important, 'pinned');
        $this->assertSame([], $this->sub()->Items()->column('ID'));
        $this->assertSame([$c->ID, $b->ID, $a->ID], $this->sub(['archived' => '1'])->Items()->column('ID'));
        $html = $this->html(['archived' => '1']);
        $this->assertStringContainsString('archivierte ausblenden', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html, 'pin button pressed');
        $this->assertStringContainsString('data-lucide="undo-2"', $html, 'restore button');
    }

    public function testTypesIconsAndFilterChips(): void
    {
        $phone = $this->comment(['Text' => 'Rückruf', 'TypeID' => $this->phoneType()->ID]);
        $memo = $this->comment(['Text' => 'Notiz']);
        $this->assertSame('phone', $phone->getTypeIcon());
        $this->assertSame('Telefonat', $phone->getTypeLabel());
        $this->assertSame('Memo', $memo->getTypeLabel(), 'default type');
        $memoType = $memo->Type();
        $this->assertTrue($memoType->exists());
        Config::modify()->set(Comment::class, 'unlabelled_types', [(string) $memoType->Code]);
        $this->assertSame('', $memo->getTypeLabel(), 'unlabelled type');
        $this->assertStringNotContainsString('Memo', $memo->getStreamMeta());
        $this->assertSame('Notiz', $memo->getSummary());
        $this->assertSame('Telefonat', $phone->getTypeLabel(), 'other types keep their label');
        Config::modify()->set(Comment::class, 'unlabelled_types', []);

        $html = $this->html();
        $this->assertStringContainsString('<i data-lucide="phone"', $html);
        $this->assertStringContainsString('?type=phone', $html);
        $this->assertSame([$phone->ID], $this->sub(['type' => 'phone'])->Items()->column('ID'));

        Config::modify()->set(CommentSubController::class, 'stream_types', false);
        $html = $this->html(['type' => 'phone']);
        $this->assertStringNotContainsString('?type=phone', $html, 'no chips');
        $this->assertCount(2, $this->sub(['type' => 'phone'])->Items(), 'type filter off');
        $this->assertNull($this->sub()->EditForm()->Fields()->dataFieldByName('TypeID'), 'no type in the form');
    }

    public function testReferencesInTheFormAndAsFilter(): void
    {
        $a = TestCourse::create(['Title' => 'Ashcombe']);
        $a->write();
        $b = TestCourse::create(['Title' => 'Bramley']);
        $b->write();
        $foreign = TestCourse::create(['Title' => 'Fremd']);
        $foreign->write();
        TestParticipant::$referenceTargets = [$a, $b];

        $field = $this->sub()->EditForm()->Fields()->dataFieldByName('FlowReferences');
        $this->assertInstanceOf(\SilverStripe\Forms\CheckboxSetField::class, $field, 'multiple choice in the form');
        $this->assertSame('Kurse', $field->Title());
        $this->assertSame(['Ashcombe', 'Bramley'], array_values($field->getSource()));

        $comment = $this->comment(['Text' => 'Test bestätigt']);
        $this->comment(['Text' => 'Ohne Bezug']);
        $afterWrite = new \ReflectionMethod(CommentSubController::class, 'afterWrite');
        $afterWrite->invoke($this->sub(), $comment, [
            'FlowReferencesShown' => '1',
            'FlowReferences' => [CommentReference::keyFor($a), CommentReference::keyFor($foreign)],
        ]);
        $this->assertSame([CommentReference::keyFor($a)], $comment->referenceKeys(), 'only offered records');
        $this->assertSame(['Ashcombe'], $comment->getReferenceTitles()->column('Title'));

        $this->assertSame([$comment->ID], $this->sub(['ref' => CommentReference::keyFor($a)])->Items()->column('ID'));
        $this->assertCount(2, $this->sub()->Items());
        $html = $this->html();
        $this->assertStringContainsString('Kurse: alle', $html);
        $this->assertStringContainsString('?ref=' . rawurlencode(CommentReference::keyFor($b)), $html);
        $this->assertStringContainsString('badge-outline">Ashcombe</span>', $html);

        $afterWrite->invoke($this->sub(), $comment, ['FlowReferencesShown' => '1']);
        $this->assertSame([], $comment->referenceKeys(), 'all unticked');
        $comment->setReferences([$b]);
        $comment->delete();
        $this->assertSame(0, CommentReference::get()->count(), 'deleted with the comment');
    }

    public function testAddTaskToAComment(): void
    {
        $memo = $this->comment(['Text' => 'Rückmeldung Bramley']);
        $actions = $this->sub()->RowActionsFor($memo);
        $this->assertSame(0, $actions->DirectActions->count(), 'pin and archive are buttons of their own');
        $labels = $actions->DropdownActions->column('Label');
        $this->assertSame(['Bearbeiten', 'Aufgabe / Wiedervorlage', 'Löschen'], $labels);
        Config::modify()->set(CommentSubController::class, 'display', 'table');
        $this->assertContains('Anzeigen', array_merge(
            $this->sub()->RowActionsFor($memo)->DirectActions->column('Label'),
            $this->sub()->RowActionsFor($memo)->DropdownActions->column('Label')
        ), 'the table keeps its actions');
        Config::modify()->set(CommentSubController::class, 'display', 'stream');
        $this->assertStringEndsWith(
            'tasks/' . $this->ruth->ID . '/add?Kind=followup&CommentID=' . $memo->ID,
            $this->sub()->TaskAddLinkFor((int) $memo->ID)
        );

        $parent = TestParticipantController::create();
        $request = new HTTPRequest('GET', 'test-participants/tasks/' . $this->ruth->ID . '/add', [
            'Kind' => 'followup', 'CommentID' => (string) $memo->ID,
        ]);
        $request->setSession(new Session([]));
        $parent->setRequest($request);
        $tasks = \Atwx\Flow\Controller\TaskSubController::create()->setParentContext($parent, (int) $this->ruth->ID);
        $tasks->setRequest($request);
        // No scaffolded dropdown of all comments of the site (out of memory on real data),
        // also when a project gives the model its own hidden fields
        Task::config()->set('fdk_hidden_fields', ['LegacyID']);
        $hidden = (new \ReflectionMethod($tasks, 'hiddenFields'))->invoke($tasks, Task::singleton());
        $this->assertContains('CommentID', $hidden);
        $this->assertContains('LegacyID', $hidden);
        Task::config()->remove('fdk_hidden_fields');
        // The add action loads the model's defaults (kind to-do) first, then the parameters
        $fields = $tasks->add($request)['Form']->Fields();
        $this->assertSame('followup', $fields->dataFieldByName('Kind')?->getValue());
        $this->assertSame($memo->ID, (int) $fields->dataFieldByName('CommentID')?->getValue());
        $data = ['Kind' => 'followup', 'Text' => '', 'DueDate' => '2026-11-25', 'MemberID' => $this->olga->ID,
            'CommentID' => $memo->ID];
        $form = $tasks->EditForm();
        $form->loadDataFrom($data);
        $tasks->save($data, $form);
        $task = Task::get()->find('CommentID', $memo->ID);
        $this->assertNotNull($task);
        $this->assertSame(
            [Task::FOLLOW_UP, '2026-11-25', $this->olga->ID],
            [$task->Kind, $task->DueDate, (int) $task->MemberID]
        );
        $this->assertSame('Rückmeldung Bramley', $task->getDisplayText());
        $this->assertStringContainsString('Wiedervorlage 25.11.', $this->html(), 'badge at the comment');
    }

    public function testUsedTypesOnlyAsChips(): void
    {
        $this->assertSame(0, $this->sub()->TypeChips()->count(), 'no comments, no chips');
        $this->comment(['Text' => 'Notiz']);
        // Only memos: nothing to filter, no chips
        $this->assertSame(0, $this->sub()->TypeChips()->count(), 'one type, no chips');
        $this->assertFalse($this->sub()->ShowTypeLabels(), 'one type, no labels');
        // Only types in use: with a call Alle, Memo, Telefonat
        $this->comment(['Text' => 'Rückruf', 'TypeID' => $this->phoneType()->ID]);
        $this->assertSame(['Alle', 'Memo', 'Telefonat'], $this->sub()->TypeChips()->column('Title'));
        $this->assertTrue($this->sub()->ShowTypeLabels(), 'two types, labels');
    }

    public function testNoScopesByDefault(): void
    {
        $this->comment(['Text' => 'Notiz']);
        $this->assertSame(0, $this->sub()->StreamScopes()->count());
        $this->assertStringNotContainsString('fdk-stream-scope', $this->html());
    }

    public function testSimpleStreamWithoutFeatures(): void
    {
        $flags = ['stream_tasks', 'stream_types', 'stream_references', 'stream_archive', 'stream_pin'];
        foreach ($flags as $flag) {
            Config::modify()->set(CommentSubController::class, $flag, false);
        }
        TestParticipant::$referenceTargets = [$this->ruth->Course()];
        $this->task(['Kind' => Task::TODO, 'Text' => 'Aufgabe']);
        $open = $this->comment(['Text' => 'Offen']);
        $archived = $this->comment(['Text' => 'Archiviert', 'IsArchived' => true]);
        $sub = $this->sub();
        $this->assertEqualsCanonicalizing([$open->ID, $archived->ID], $sub->Items()->column('ID'), 'all in the stream');
        $html = $this->html();
        $this->assertStringNotContainsString('fdk-tasks', $html);
        $this->assertStringNotContainsString('archivierte einblenden', $html);
        $this->assertStringNotContainsString('fdk-comment-filters', $html);
        $this->assertStringNotContainsString('fdk-comment-pin', $html);
        $this->assertStringNotContainsString('fdk-comment-archive', $html);
        $this->assertNull($sub->EditForm()->Fields()->dataFieldByName('FlowReferences'));
        $labels = $sub->RowActionsFor($open)->DropdownActions->column('Label');
        $this->assertNotContains('Aufgabe / Wiedervorlage', $labels);
    }

    public function testAuthorStaysWhenSomeoneElseEdits(): void
    {
        $comment = $this->comment(['Text' => 'Anrufen']);
        $this->assertStringContainsString('Olga Ost', $comment->getStreamMeta());
        $this->assertSame('', $comment->getEditedByNote());

        $kai = Member::create(['Email' => 'kai@example.com', 'FirstName' => 'Kai', 'Surname' => 'Klein']);
        $kai->write();
        $this->logInAs($kai);
        $comment->Text = 'Zurückrufen';
        $comment->write();
        $comment = Comment::get()->byID($comment->ID);
        $this->assertStringContainsString('Olga Ost', $comment->getStreamMeta(), 'the author, not the editor');
        $this->assertStringNotContainsString('Kai Klein', $comment->getStreamMeta());
        $this->assertSame('bearbeitet von Kai Klein', $comment->getEditedByNote());

        $this->logInAs($this->olga);
        $this->assertStringContainsString('bearbeitet von Kai Klein', $this->html());
    }

    public function testCountTodoBasket(): void
    {
        $this->task(['Kind' => Task::TODO, 'Text' => 'Korb']);
        $this->task(['Kind' => Task::TODO, 'Text' => 'Meins', 'MemberID' => $this->olga->ID]);
        $this->task(['Kind' => Task::TODO, 'Text' => 'Korb erledigt', 'IsDone' => true]);
        $this->task(['Kind' => Task::FOLLOW_UP, 'Text' => 'Wiedervorlage ohne Person']);
        $this->assertSame(1, FollowUpController::countTodoBasket());
        $this->assertSame(1, FollowUpController::countTodos());
        $this->logOut();
        $this->assertSame(0, FollowUpController::countTodoBasket());
    }

    private function statusOf(callable $call): int
    {
        try {
            $call();
        } catch (HTTPResponse_Exception $e) {
            return $e->getResponse()->getStatusCode();
        }
        return 200;
    }
}
