<?php

namespace Atwx\Flow\Model;

use Atwx\SilverstripeFrontdeskKit\Catalog\CatalogEntry;
use Atwx\SilverstripeFrontdeskKit\Catalog\Catalogs;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\ORM\DB;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A comment on any record (case file, person, school, ...): a note with a
 * maintainable type (catalog flow_comment_type), text, references to further
 * records and the mark "important" (pinned). Comments are archived instead of
 * done; to-dos, follow-ups and appointments are tasks (Task), optionally
 * attached to a comment (Tasks()).
 *
 * The author (CreatedBy) stays when someone else edits the comment
 * (LastEditedBy).
 *
 * @property ?string $Text
 * @property bool $Important
 * @property bool $IsArchived
 * @property ?string $ArchivedAt
 * @property int $RecordID
 * @property string $RecordClass
 * @property int $TypeID
 * @property int $CreatedByID
 * @property int $LastEditedByID
 * @property int $ArchivedByID
 * @method DataObject Record()
 * @method CatalogEntry Type()
 * @method Member CreatedBy()
 * @method Member LastEditedBy()
 * @method Member ArchivedBy()
 * @method \SilverStripe\ORM\HasManyList<CommentReference> References()
 * @method \SilverStripe\ORM\HasManyList<Task> Tasks()
 */
class Comment extends DataObject
{
    use RecordEntryTrait;

    public const string TYPE_CATALOG = 'flow_comment_type';

    /**
     * Longest text.
     */
    private static int $max_length = 2000;

    /**
     * Codes of comment types shown without a label anywhere (stream, follow-up
     * pages, timeline), e.g. the plain default type "memo".
     *
     * @config
     * @var list<string>
     */
    private static array $unlabelled_types = [];

    private static string $table_name = 'Flow_Comment';

    private static array $db = [
        'Text' => 'Text',
        'Important' => 'Boolean',
        'IsArchived' => 'Boolean',
        'ArchivedAt' => 'Datetime',
    ];

    private static array $has_one = [
        'Record' => DataObject::class,
        'Type' => CatalogEntry::class,
        'CreatedBy' => Member::class,
        'LastEditedBy' => Member::class,
        'ArchivedBy' => Member::class,
    ];

    private static array $has_many = [
        'References' => CommentReference::class,
        'Tasks' => Task::class . '.Comment',
    ];

    private static array $cascade_deletes = [
        'References',
    ];

    private static array $catalog_fields = [
        'Type' => self::TYPE_CATALOG,
    ];

    private static array $summary_fields = [
        'Created.Nice',
        'Text',
        'CreatedBy.Name',
    ];

    private static string $default_sort = 'Created DESC, ID DESC';

    /**
     * The record that holds the comments of a record: itself, or what its
     * method flowCommentRecord() returns (e.g. the child of a student record).
     * Used by the sub-list, follow-up rules and the timeline alike.
     */
    public static function recordFor(DataObject $record): DataObject
    {
        if ($record->hasMethod('flowCommentRecord')) {
            $target = $record->flowCommentRecord();
            if ($target instanceof DataObject && $target->exists()) {
                return $target;
            }
        }
        return $record;
    }

    /**
     * Creates the comment type Memo as default when the catalog has no entries
     * (also for seeders that empty the catalogs). Returns the default entry.
     */
    public static function ensureDefaultType(): ?CatalogEntry
    {
        $catalogs = Catalogs::singleton();
        if (!$catalogs->exists(self::TYPE_CATALOG)) {
            return null;
        }
        if (!$catalogs->all(self::TYPE_CATALOG)->exists()) {
            $catalogs->sync(self::TYPE_CATALOG, ['memo' => ['Title' => 'Memo', 'IsDefault' => true]]);
        }
        return $catalogs->defaultEntry(self::TYPE_CATALOG);
    }

    /**
     * Comments of a record (stored on the record itself; see recordFor()).
     *
     * @return DataList<Comment>
     */
    public static function forRecord(DataObject $record): DataList
    {
        // PHPStan reports static<T> from DataList::filter() as incompatible with DataList<T>.
        // @phpstan-ignore return.type
        return self::get()->filter(['RecordClass' => $record->ClassName, 'RecordID' => (int) $record->ID]);
    }

    /**
     * Order of the comment list of a record: pinned (important) ones first,
     * then the rest; within those newest first.
     *
     * @template T of DataList
     * @param T $list
     * @return T
     */
    public static function streamOrder(DataList $list): DataList
    {
        return $list->orderBy(
            '"Flow_Comment"."Important" DESC, "Flow_Comment"."Created" DESC, "Flow_Comment"."ID" DESC'
        );
    }

    /**
     * @deprecated The table display orders like the stream.
     * @template T of DataList
     * @param T $list
     * @return T
     */
    public static function inListOrder(DataList $list): DataList
    {
        return self::streamOrder($list);
    }

    /**
     * Highlighted in the stream: pinned (important) comments.
     */
    public function getStreamHighlight(): bool
    {
        return (bool) $this->Important;
    }

    /**
     * Meta line of the stream: "13.11.2026 // Olga Organisation // Telefonat",
     * with the author (as in the old system the author stays when someone
     * else edits the entry; see getEditedByNote()).
     */
    public function getStreamMeta(): string
    {
        $parts = [$this->getStreamMetaWithoutType()];
        $type = $this->getTypeLabel();
        if ($type !== '') {
            $parts[] = $type;
        }
        return implode(' // ', $parts);
    }

    /**
     * Tasks of the comment, open ones first.
     *
     * @return DataList<Task>
     */
    public function getTaskList(): DataList
    {
        return Task::dueOrder($this->Tasks(), true);
    }

    /**
     * Icon of the comment's type (Lucide name), "" without one.
     */
    public function getTypeIcon(): string
    {
        $type = $this->Type();
        return $type instanceof CommentType ? (string) $type->Icon : '';
    }

    /**
     * Label of the comment's type, "" without one or for an unlabelled type.
     */
    public function getTypeLabel(): string
    {
        $type = $this->Type();
        $unlabelled = (array) static::config()->get('unlabelled_types');
        if (!$type->exists() || in_array((string) $type->Code, $unlabelled, true)) {
            return '';
        }
        return (string) $type->getLabel();
    }

    /**
     * Titles of the referenced records that still exist.
     *
     * @return \SilverStripe\Model\List\ArrayList<\SilverStripe\Model\ArrayData>
     */
    public function getReferenceTitles(): \SilverStripe\Model\List\ArrayList
    {
        $titles = \SilverStripe\Model\List\ArrayList::create();
        foreach ($this->References() as $reference) {
            $target = $reference->Target();
            if ($target->exists()) {
                $titles->push(\SilverStripe\Model\ArrayData::create(['Title' => $target->getTitle()]));
            }
        }
        return $titles;
    }

    /**
     * Keys of the referenced records (CommentReference::keyFor()).
     *
     * @return array<int, string>
     */
    public function referenceKeys(): array
    {
        return array_map(fn (CommentReference $reference) => $reference->getKey(), $this->References()->toArray());
    }

    /**
     * Replaces the references by the given records.
     *
     * @param iterable<DataObject> $targets
     */
    public function setReferences(iterable $targets): void
    {
        $keep = [];
        foreach ($targets as $target) {
            $keep[CommentReference::keyFor($target)] = $target;
        }
        foreach ($this->References() as $reference) {
            if (isset($keep[$reference->getKey()])) {
                unset($keep[$reference->getKey()]);
            } else {
                $reference->delete();
            }
        }
        foreach ($keep as $target) {
            CommentReference::create([
                'CommentID' => $this->ID,
                'TargetClass' => $target->ClassName,
                'TargetID' => $target->ID,
            ])->write();
        }
    }

    /**
     * The records a comment on this record may refer to: what the record's
     * method flowCommentReferences() returns (e.g. the schools of a case's
     * school choice), keyed by CommentReference::keyFor().
     *
     * @return array<string, DataObject>
     */
    public static function referenceOptionsFor(DataObject $record): array
    {
        if (!$record->hasMethod('flowCommentReferences')) {
            return [];
        }
        $options = [];
        foreach ($record->flowCommentReferences() ?? [] as $target) {
            if ($target instanceof DataObject && $target->exists()) {
                $options[CommentReference::keyFor($target)] = $target;
            }
        }
        return $options;
    }

    /**
     * Label of the references of a record's comments (its method
     * flowCommentReferencesTitle(), default "References").
     */
    public static function referencesTitleFor(DataObject $record): string
    {
        $title = $record->hasMethod('flowCommentReferencesTitle') ? (string) $record->flowCommentReferencesTitle() : '';
        return $title !== '' ? $title : _t(self::class . '.REFERENCES', 'References');
    }

    /**
     * The text with line breaks, escaped.
     */
    public function getTextHtml(): DBHTMLText
    {
        return self::plainTextHtml((string) $this->Text);
    }

    /**
     * The text on one line, shortened.
     */
    public function getShortText(int $length = 80): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $this->Text));
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }

    /**
     * Text on one line for the timeline: "Memo: call the school".
     */
    public function getSummary(): string
    {
        $type = $this->getTypeLabel();
        return ($type !== '' ? $type . ': ' : '') . (string) $this->Text;
    }

    /**
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Type'] = $labels['TypeID'] = _t(self::class . '.has_one_Type', 'Type');
        $labels['Text'] = _t(self::class . '.db_Text', 'Text');
        $labels['Important'] = _t(self::class . '.db_Important', 'Important');
        $labels['IsArchived'] = $labels['IsArchived.Nice'] = _t(self::class . '.db_IsArchived', 'Archived');
        $labels['Created'] = $labels['Created.Nice'] = _t(self::class . '.db_Created', 'Date');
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
                self::class . '.TEXT_TOO_LONG',
                'At most {max} characters, please.',
                ['max' => $max]
            ));
        }
        if (trim((string) $this->Text) === '') {
            $result->addFieldError('Text', _t(self::class . '.TEXT_REQUIRED', 'Please enter a text.'));
        }
        return $result;
    }

    /**
     * Author, last editor, default type (the catalog's default entry) and who
     * archived it when.
     */
    protected function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        if (!$this->isInDB() && !$this->TypeID && Catalogs::singleton()->exists(self::TYPE_CATALOG)) {
            $this->TypeID = (int) Catalogs::singleton()->defaultEntry(self::TYPE_CATALOG)?->ID;
        }
        $this->stampAuthor();
        if ($this->isChanged('IsArchived', DataObject::CHANGE_VALUE)) {
            $this->ArchivedAt = $this->IsArchived ? date('Y-m-d H:i:s') : null;
            $this->ArchivedByID = $this->IsArchived ? (int) Security::getCurrentUser()?->ID : 0;
        }
    }

    /**
     * Tasks of the comment stay: those without their own text get the
     * comment's text.
     */
    protected function onBeforeDelete(): void
    {
        parent::onBeforeDelete();
        foreach ($this->Tasks() as $task) {
            if (trim((string) $task->Text) === '') {
                $task->Text = $this->Text;
            }
            $task->CommentID = 0;
            $task->write();
        }
    }

    /**
     * The comment type Memo (default) when there are no types yet. Follow-ups of
     * earlier versions (Flow_FollowUp) become tasks of kind follow-up; the old
     * table is then renamed to _obsolete_Flow_FollowUp.
     */
    public function requireDefaultRecords(): void
    {
        parent::requireDefaultRecords();
        $catalogs = Catalogs::singleton();
        if ($catalogs->exists(self::TYPE_CATALOG) && !$catalogs->all(self::TYPE_CATALOG)->exists()) {
            self::ensureDefaultType();
            DB::alteration_message('Created the comment type Memo', 'created');
        }
        $tables = DB::table_list();
        if (!isset($tables[strtolower('Flow_FollowUp')])) {
            return;
        }
        DB::query(
            'INSERT INTO "Flow_Task" ("ClassName", "Created", "LastEdited", "Kind", "Text", "DueDate",'
            . ' "IsDone", "DoneAt", "RecordClass", "RecordID", "MemberID", "RuleID", "CreatedByID", "DoneByID")'
            . ' SELECT ' . DB::get_conn()->quoteString(Task::class) . ', "Created", "LastEdited", '
            . DB::get_conn()->quoteString(Task::FOLLOW_UP) . ', "Text", "DueDate", "IsDone", "DoneAt",'
            . ' "CaseClass", "CaseID", "MemberID", "RuleID", "CreatedByID", "DoneByID" FROM "Flow_FollowUp"'
        );
        $count = DB::affected_rows();
        $renameTo = '_obsolete_Flow_FollowUp';
        for ($suffix = 2; isset($tables[strtolower($renameTo)]); $suffix++) {
            $renameTo = '_obsolete_Flow_FollowUp' . $suffix;
        }
        DB::get_schema()->renameTable('Flow_FollowUp', $renameTo);
        DB::alteration_message("Moved {$count} follow-ups to Flow_Task", 'changed');
    }
}
