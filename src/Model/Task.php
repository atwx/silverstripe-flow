<?php

namespace Atwx\Flow\Model;

use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A task on any record (case file, person, school, ...): to-do, follow-up
 * ("Wiedervorlage") or appointment, with text, optional date and time, the
 * member responsible, and done. Tasks are ticked off instead of deleted.
 *
 * A task may belong to a comment (Comment), e.g. a follow-up on a phone
 * call; without its own text it shows the comment's text. Tasks are created
 * on their own as well, and by follow-up rules (Rule).
 *
 * @property string $Kind todo, followup or appointment
 * @property ?string $Text
 * @property ?string $DueDate
 * @property ?string $DueTime
 * @property bool $IsDone
 * @property ?string $DoneAt
 * @property int $RecordID
 * @property string $RecordClass
 * @property int $CommentID
 * @property int $MemberID
 * @property int $RuleID
 * @property int $CreatedByID
 * @property int $LastEditedByID
 * @property int $DoneByID
 * @method DataObject Record()
 * @method Comment Comment()
 * @method Member Member()
 * @method FollowUpRule Rule()
 * @method Member CreatedBy()
 * @method Member LastEditedBy()
 * @method Member DoneBy()
 */
class Task extends DataObject
{
    use RecordEntryTrait;

    public const string TODO = 'todo';
    public const string FOLLOW_UP = 'followup';
    public const string APPOINTMENT = 'appointment';

    /**
     * All kinds, in the order of the task area.
     */
    public const array KINDS = [self::TODO, self::FOLLOW_UP, self::APPOINTMENT];

    /**
     * Kinds that are due (daily mail, "due" counters); appointments are not.
     */
    public const array DUE_KINDS = [self::FOLLOW_UP, self::TODO];

    private static int $max_length = 2000;

    private static string $table_name = 'Flow_Task';

    private static array $db = [
        'Kind' => "Enum('todo,followup,appointment', 'todo')",
        'Text' => 'Text',
        'DueDate' => 'Date',
        'DueTime' => 'Time',
        'IsDone' => 'Boolean',
        'DoneAt' => 'Datetime',
    ];

    private static array $defaults = [
        'Kind' => self::TODO,
    ];

    /**
     * Not scaffolded in the frontdesk forms: a dropdown of all comments of the
     * site would be loaded first (out of memory with many comments); the task
     * form sets the comment itself.
     *
     * @var array<int, string>
     */
    private static array $fdk_hidden_fields = ['Comment'];

    private static array $has_one = [
        'Record' => DataObject::class,
        'Comment' => Comment::class,
        'Member' => Member::class,
        'Rule' => FollowUpRule::class,
        'CreatedBy' => Member::class,
        'LastEditedBy' => Member::class,
        'DoneBy' => Member::class,
    ];

    private static array $indexes = [
        'Open' => ['type' => 'index', 'columns' => ['IsDone', 'Kind', 'DueDate']],
    ];

    private static array $summary_fields = [
        'DueDate.Nice',
        'Text',
        'Member.Name',
    ];

    private static string $default_sort = 'IsDone ASC, DueDate ASC, ID ASC';

    /**
     * @return array<string, string>
     */
    public static function kindOptions(): array
    {
        return [
            self::TODO => _t(self::class . '.KIND_TODO', 'To-do'),
            self::FOLLOW_UP => _t(self::class . '.KIND_FOLLOW_UP', 'Follow-up'),
            self::APPOINTMENT => _t(self::class . '.KIND_APPOINTMENT', 'Appointment'),
        ];
    }

    /**
     * Plural titles of the groups in the task area.
     *
     * @return array<string, string>
     */
    public static function kindTitles(): array
    {
        return [
            self::TODO => _t(self::class . '.KINDS_TODO', 'To-dos'),
            self::FOLLOW_UP => _t(self::class . '.KINDS_FOLLOW_UP', 'Follow-ups'),
            self::APPOINTMENT => _t(self::class . '.KINDS_APPOINTMENT', 'Appointments'),
        ];
    }

    /**
     * Tasks of a record (stored where its comments are; see Comment::recordFor()).
     *
     * @return DataList<Task>
     */
    public static function forRecord(DataObject $record): DataList
    {
        // @phpstan-ignore return.type
        return self::get()->filter(['RecordClass' => $record->ClassName, 'RecordID' => (int) $record->ID]);
    }

    /**
     * Earliest date first, tasks without a date last (open ones before done
     * ones with $openFirst).
     *
     * @template T of DataList
     * @param T $list
     * @return T
     */
    public static function dueOrder(DataList $list, bool $openFirst = false): DataList
    {
        return $list->orderBy(
            ($openFirst ? '"Flow_Task"."IsDone" ASC, ' : '')
            . 'CASE WHEN "Flow_Task"."DueDate" IS NULL THEN 1 ELSE 0 END, "Flow_Task"."DueDate" ASC,'
            . ' "Flow_Task"."DueTime" ASC, "Flow_Task"."Created" ASC, "Flow_Task"."ID" ASC'
        );
    }

    /**
     * The task's own text, else the text of its comment.
     */
    public function getDisplayText(): string
    {
        $text = trim((string) $this->Text);
        $comment = $this->CommentID ? $this->Comment() : null;
        if ($text === '' && $comment && $comment->exists()) {
            $text = trim((string) $comment->Text);
        }
        return $text;
    }

    public function getTextHtml(): DBHTMLText
    {
        return self::plainTextHtml($this->getDisplayText());
    }

    /**
     * The text on one line, shortened: for lists and labels.
     */
    public function getShortText(int $length = 120): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $this->getDisplayText()));
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    public function getKindLabel(): string
    {
        return self::kindOptions()[(string) $this->Kind] ?? (string) $this->Kind;
    }

    /**
     * Lucide icon of the kind.
     */
    public function getKindIcon(): string
    {
        return [
            self::TODO => 'square-check',
            self::FOLLOW_UP => 'alarm-clock',
            self::APPOINTMENT => 'calendar',
        ][(string) $this->Kind] ?? 'circle';
    }

    /**
     * Date (and time) as dd.mm.yyyy hh:mm.
     */
    public function getDueLabel(): string
    {
        if (!$this->DueDate) {
            return '';
        }
        $date = date('d.m.Y', (int) strtotime((string) $this->DueDate));
        return $this->DueTime ? $date . ' ' . substr((string) $this->DueTime, 0, 5) : $date;
    }

    /**
     * Short date for the task area: "20.11." (with the year when not this
     * year), plus the time.
     */
    public function getDueShort(): string
    {
        if (!$this->DueDate) {
            return '';
        }
        $time = (int) strtotime((string) $this->DueDate);
        $date = date('Y', $time) === date('Y') ? date('d.m.', $time) : date('d.m.Y', $time);
        return $this->DueTime ? $date . ' ' . substr((string) $this->DueTime, 0, 5) : $date;
    }

    /**
     * Line of a task under its comment: "Wiedervorlage 20.11. · AB".
     */
    public function getBadgeLine(): string
    {
        $parts = [$this->getKindLabel() . ($this->DueDate ? ' ' . $this->getDueShort() : '')];
        if ($this->MemberID && $this->Member()->exists()) {
            $parts[] = self::initials($this->Member());
        }
        return implode(' · ', $parts);
    }

    /**
     * The member responsible as initials, "" without one.
     */
    public function getMemberInitials(): string
    {
        return $this->MemberID && $this->Member()->exists() ? self::initials($this->Member()) : '';
    }

    public static function initials(Member $member): string
    {
        $initials = mb_substr((string) $member->FirstName, 0, 1) . mb_substr((string) $member->Surname, 0, 1);
        return mb_strtoupper($initials !== '' ? $initials : mb_substr((string) $member->Email, 0, 2));
    }

    public function isDueKind(): bool
    {
        return in_array((string) $this->Kind, self::DUE_KINDS, true);
    }

    /**
     * Open to-do or follow-up whose date has passed.
     */
    public function isOverdue(): bool
    {
        return $this->isDueKind() && !$this->IsDone && $this->DueDate && $this->DueDate < date('Y-m-d');
    }

    /**
     * Open to-do or follow-up due today.
     */
    public function isDueToday(): bool
    {
        return $this->isDueKind() && !$this->IsDone && $this->DueDate === date('Y-m-d');
    }

    public function isUpcoming(): bool
    {
        return !$this->IsDone && $this->DueDate && $this->DueDate >= date('Y-m-d');
    }

    /**
     * Kind and member responsible in front of the text: "Follow-up (Olga Organisation):".
     */
    public function getStreamLead(): string
    {
        $member = $this->Member();
        return $this->getKindLabel() . ($member->exists() ? ' (' . $member->getName() . ')' : '') . ':';
    }

    /**
     * Meta line of the work list: "13.11.2026 // Olga Organisation".
     */
    public function getStreamMeta(): string
    {
        return $this->getStreamMetaWithoutType();
    }

    /**
     * Text with the kind and the member responsible in front: "Follow-up (Anna): call the school".
     */
    public function getSummary(): string
    {
        return $this->getStreamLead() . ' ' . $this->getDisplayText();
    }

    /**
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Kind'] = _t(self::class . '.db_Kind', 'Kind');
        $labels['Text'] = _t(self::class . '.db_Text', 'Text');
        $labels['DueDate'] = $labels['DueDate.Nice'] = _t(self::class . '.db_DueDate', 'Date');
        $labels['DueTime'] = _t(self::class . '.db_DueTime', 'Time');
        $labels['Member'] = $labels['MemberID'] = $labels['Member.Name'] = _t(
            self::class . '.has_one_Member',
            'Responsible'
        );
        $labels['IsDone'] = $labels['IsDone.Nice'] = _t(self::class . '.db_IsDone', 'Done');
        $labels['Comment'] = $labels['CommentID'] = _t(self::class . '.has_one_Comment', 'Comment');
        $labels['CreatedBy'] = $labels['CreatedBy.Name'] = _t(self::class . '.has_one_CreatedBy', 'Author');
        $labels['RecordTitle'] = _t(self::class . '.RECORD', 'Record');
        return $labels;
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        $max = (int) static::config()->get('max_length');
        if ($max > 0 && mb_strlen((string) $this->Text) > $max) {
            $result->addFieldError('Text', _t(
                Comment::class . '.TEXT_TOO_LONG',
                'At most {max} characters, please.',
                ['max' => $max]
            ));
        }
        // A task on a comment may go without its own text
        if (trim((string) $this->Text) === '' && !$this->CommentID) {
            $result->addFieldError('Text', _t(Comment::class . '.TEXT_REQUIRED', 'Please enter a text.'));
        }
        if (!in_array((string) $this->Kind, self::KINDS, true)) {
            $result->addFieldError('Kind', _t(self::class . '.KIND_REQUIRED', 'Please choose a kind.'));
        }
        return $result;
    }

    /**
     * Author, last editor, and who closed it when.
     */
    protected function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        $this->stampAuthor();
        if ($this->isChanged('IsDone', DataObject::CHANGE_VALUE)) {
            // Imports may set when and by whom; otherwise now and the current member
            if (!$this->IsDone) {
                $this->DoneAt = null;
                $this->DoneByID = 0;
            } else {
                if (!$this->DoneAt || !$this->isChanged('DoneAt', DataObject::CHANGE_VALUE)) {
                    $this->DoneAt = date('Y-m-d H:i:s');
                }
                if (!$this->isChanged('DoneByID', DataObject::CHANGE_VALUE)) {
                    $this->DoneByID = (int) Security::getCurrentUser()?->ID;
                }
            }
        }
    }

    /**
     * Tasks of earlier versions were comments of a kind other than memo
     * (columns Kind, DueDate ... of Flow_Comment, kept as _obsolete_* by
     * dev/build). They become tasks: with the comment's text, the comment
     * removed; a comment with references stays (as a memo) and gets the task.
     * Columns that extensions add to both tables (e.g. a LegacyID) are
     * copied. Done memos become archived. The old columns are dropped
     * afterwards.
     */
    public function requireDefaultRecords(): void
    {
        parent::requireDefaultRecords();
        $tables = DB::table_list();
        if (!isset($tables[strtolower('Flow_Comment')])) {
            return;
        }
        $columns = DB::field_list('Flow_Comment');
        $current = DataObject::getSchema()->databaseFields(Comment::class);
        $old = fn (string $name): ?string => isset($columns['_obsolete_' . $name])
            ? '_obsolete_' . $name
            : (isset($columns[$name]) && !isset($current[$name]) ? $name : null);
        $kind = $old('Kind');
        if ($kind === null) {
            return;
        }
        $col = fn (string $name, string $default = 'NULL'): string => ($found = $old($name)) !== null
            ? '"Flow_Comment"."' . $found . '"'
            : $default;
        $conn = DB::get_conn();
        $set = ['ID', 'ClassName', 'Created', 'LastEdited', 'Kind', 'Text', 'DueDate', 'DueTime', 'IsDone', 'DoneAt',
            'RecordClass', 'RecordID', 'CommentID', 'MemberID', 'RuleID', 'CreatedByID', 'LastEditedByID', 'DoneByID'];
        $extra = array_values(array_diff(
            array_keys(array_intersect_key($columns, DB::field_list('Flow_Task'))),
            $set
        ));
        $moved = 0;
        $extraSelect = implode('', array_map(fn (string $name) => ', "' . $name . '"', $extra));
        $rows = DB::query(sprintf(
            'SELECT "ID", "Created", "LastEdited", "Text", "RecordClass", "RecordID", "CreatedByID", "LastEditedByID"'
            . $extraSelect . ','
            . ' %s AS "OldKind", %s AS "OldDueDate", %s AS "OldDueTime", %s AS "OldIsDone", %s AS "OldDoneAt",'
            . ' %s AS "OldMemberID", %s AS "OldRuleID", %s AS "OldDoneByID",'
            . ' (SELECT COUNT(*) FROM "Flow_CommentReference" r WHERE r."CommentID" = "Flow_Comment"."ID") AS "Refs"'
            . ' FROM "Flow_Comment" WHERE %s IN (\'followup\', \'todo\', \'appointment\')',
            $col('Kind'),
            $col('DueDate'),
            $col('DueTime'),
            $col('IsDone', '0'),
            $col('DoneAt'),
            $col('MemberID', '0'),
            $col('RuleID', '0'),
            $col('DoneByID', '0'),
            $col('Kind')
        ));
        foreach ($rows as $row) {
            $keep = (int) $row['Refs'] > 0;
            DB::prepared_query(
                'INSERT INTO "Flow_Task" ("ClassName", "Created", "LastEdited", "Kind", "Text", "DueDate", "DueTime",'
                . ' "IsDone", "DoneAt", "RecordClass", "RecordID", "CommentID", "MemberID", "RuleID", "CreatedByID",'
                . ' "LastEditedByID", "DoneByID"' . $extraSelect . ') VALUES ('
                . implode(', ', array_fill(0, 17 + count($extra), '?')) . ')',
                array_merge([
                    self::class, $row['Created'], $row['LastEdited'], $row['OldKind'],
                    $keep ? null : $row['Text'], $row['OldDueDate'], $row['OldDueTime'],
                    (int) $row['OldIsDone'], $row['OldDoneAt'], $row['RecordClass'], (int) $row['RecordID'],
                    $keep ? (int) $row['ID'] : 0, (int) $row['OldMemberID'], (int) $row['OldRuleID'],
                    (int) $row['CreatedByID'], (int) $row['LastEditedByID'], (int) $row['OldDoneByID'],
                ], array_map(fn (string $name) => $row[$name], $extra))
            );
            if (!$keep) {
                DB::prepared_query('DELETE FROM "Flow_Comment" WHERE "ID" = ?', [(int) $row['ID']]);
            }
            $moved++;
        }
        $isDone = $old('IsDone');
        if ($isDone !== null) {
            DB::query(sprintf(
                'UPDATE "Flow_Comment" SET "IsArchived" = 1, "ArchivedAt" = %s, "ArchivedByID" = %s'
                . ' WHERE "%s" = 1 AND "%s" = %s',
                $col('DoneAt'),
                $col('DoneByID', '0'),
                $isDone,
                $kind,
                $conn->quoteString('memo')
            ));
        }
        foreach (['Kind', 'DueDate', 'DueTime', 'IsDone', 'DoneAt', 'MemberID', 'RuleID', 'DoneByID'] as $name) {
            $found = $old($name);
            if ($found !== null) {
                DB::query('ALTER TABLE "Flow_Comment" DROP COLUMN "' . $found . '"');
            }
        }
        DB::alteration_message(
            "Moved {$moved} to-dos, follow-ups and appointments from Flow_Comment to Flow_Task",
            'changed'
        );
    }
}
