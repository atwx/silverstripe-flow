<?php

namespace Atwx\Flow\Tests\Model;

use Atwx\Flow\Model\Comment;
use Atwx\Flow\Model\Task;
use Atwx\Flow\Tests\Stubs\TestCourse;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;

/**
 * Comments of the kinds to-do, follow-up and appointment of earlier versions
 * become tasks. Alone in its class: the table change ends the transaction
 * of the test.
 */
class TaskMigrationTest extends SapphireTest
{
    protected $usesDatabase = true;

    /**
     * @var array<int, class-string<DataObject>>
     */
    protected static $extra_dataobjects = [
        TestCourse::class,
    ];

    private Member $olga;

    protected function setUp(): void
    {
        parent::setUp();
        $this->olga = Member::create(['Email' => 'olga.migration@example.com', 'FirstName' => 'Olga']);
        $this->olga->write();
    }

    private function course(): TestCourse
    {
        $course = TestCourse::create(['Title' => 'Kurs']);
        $course->write();
        return $course;
    }

    private function comment(DataObject $record, string $text): Comment
    {
        $comment = Comment::create(['RecordClass' => $record->ClassName, 'RecordID' => $record->ID, 'Text' => $text]);
        $comment->write();
        return $comment;
    }

    public function testTaskCommentsOfEarlierVersionsBecomeTasks(): void
    {
        $course = $this->course();
        DB::query('ALTER TABLE "Flow_Comment" ADD "_obsolete_Kind" VARCHAR(20), ADD "_obsolete_DueDate" DATE,'
            . ' ADD "_obsolete_IsDone" TINYINT, ADD "_obsolete_MemberID" INT');
        $memo = $this->comment($course, 'Notiz');
        $doneMemo = $this->comment($course, 'Erledigte Notiz');
        $todo = $this->comment($course, 'Zeugnis anfordern');
        $withRef = $this->comment($course, 'Schule fragen');
        $withRef->setReferences([$course]);
        $set = fn (Comment $c, string $kind, int $done, ?string $date) => DB::prepared_query(
            'UPDATE "Flow_Comment" SET "_obsolete_Kind" = ?, "_obsolete_IsDone" = ?, "_obsolete_DueDate" = ?,'
            . ' "_obsolete_MemberID" = ? WHERE "ID" = ?',
            [$kind, $done, $date, $this->olga->ID, $c->ID]
        );
        $set($memo, 'memo', 0, null);
        $set($doneMemo, 'memo', 1, null);
        $set($todo, 'todo', 0, '2026-03-01');
        $set($withRef, 'followup', 1, '2026-02-01');

        Task::singleton()->requireDefaultRecords();

        $texts = Comment::forRecord($course)->sort('ID')->column('Text');
        $this->assertSame(['Notiz', 'Erledigte Notiz', 'Schule fragen'], $texts);
        $this->assertTrue((bool) Comment::get()->byID($doneMemo->ID)?->IsArchived, 'done memo archived');
        $this->assertFalse((bool) Comment::get()->byID($memo->ID)?->IsArchived);
        $task = Task::get()->find('Text', 'Zeugnis anfordern');
        $this->assertNotNull($task);
        $this->assertSame(
            [Task::TODO, '2026-03-01', (int) $this->olga->ID],
            [$task->Kind, $task->DueDate, (int) $task->MemberID]
        );
        $followUp = Task::get()->find('CommentID', $withRef->ID);
        $this->assertNotNull($followUp, 'comment with references kept, task attached');
        $this->assertTrue((bool) $followUp->IsDone);
        $this->assertSame('Schule fragen', $followUp->getDisplayText());
        $this->assertArrayNotHasKey('_obsolete_Kind', DB::field_list('Flow_Comment'), 'old columns dropped');
    }
}
