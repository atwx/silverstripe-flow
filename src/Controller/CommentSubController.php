<?php

namespace Atwx\Flow\Controller;

use Atwx\Flow\Model\Comment;
use Atwx\Flow\Model\CommentReference;
use Atwx\Flow\Model\Task;
use Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskSubController;
use Atwx\SilverstripeFrontdeskKit\Catalog\Catalogs;
use Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController;
use Atwx\SilverstripeFrontdeskKit\Table\ColumnCollection;
use Atwx\SilverstripeFrontdeskKit\Table\RowAction;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Forms\CheckboxSetField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\ORM\DataList;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\SecurityToken;

/**
 * Comments of a record: list (pinned ones first, then the newest), add,
 * edit, pin, archive, delete. In the stream display the record's to-dos,
 * follow-ups and appointments (Task) are shown above the comments; their
 * forms are in TaskSubController. Part of every FlowCaseController; other
 * controllers get it with CommentsControllerExtension.
 */
class CommentSubController extends FrontdeskSubController
{
    private static string $managed_model = Comment::class;

    private static string $url_segment = 'comments';

    private static string $title = 'Kommentare';

    /**
     * 'table': the comments as a sub-list table; 'stream': as a stream
     * (meta line, type, text; pinned ones first and highlighted).
     */
    private static string $display = 'table';

    /**
     * Stream only: the record's to-dos, follow-ups and appointments above
     * the stream, each kind for itself, to tick off, edit and add.
     */
    private static bool $stream_tasks = true;

    /**
     * Stream only: icon and label of the comment type on each entry, filter
     * chips "All" + types. Off: no types in the stream and in the form.
     */
    private static bool $stream_types = true;

    /**
     * References to further records (the comment record's
     * flowCommentReferences()): multiple choice in the form, labels on the
     * entries and a select field as filter in the stream.
     */
    private static bool $stream_references = true;

    /**
     * Stream only: comments are archived (button at each entry, "Archive
     * selected"); archived ones are hidden until "Show N archived".
     */
    private static bool $stream_archive = true;

    /**
     * Stream only: buttons to pin a comment (mark it important) and to add
     * a task (to-do, follow-up, appointment) to it.
     */
    private static bool $stream_pin = true;

    private static array $allowed_actions = [
        'deleteselected' => '->canEdit',
        'archiveselected' => '->canEdit',
        'togglearchive' => '->canEdit',
        'togglepin' => '->canEdit',
        'toggletask' => '->canEdit',
    ];

    /**
     * The record the comments belong to (null when the parent does not exist).
     */
    public function commentRecord(): ?DataObject
    {
        $parent = $this->parentController;
        $class = (string) $parent?->getManagedModel();
        if (!$parent || $class === '' || !class_exists($class)) {
            return null;
        }
        $record = DataObject::get_by_id($class, $this->getParentID());
        if (!$record) {
            return null;
        }
        $record = Comment::recordFor($record);
        if ($parent->hasMethod('commentRecordFor')) {
            $record = $parent->commentRecordFor($record);
        }
        return $record instanceof DataObject && $record->exists() ? $record : null;
    }

    /**
     * @return DataList<Comment>
     */
    protected function getBaseQuery(): DataList
    {
        $record = $this->commentRecord();
        return Comment::streamOrder($record ? Comment::forRecord($record) : Comment::get()->filter('ID', 0));
    }

    /**
     * The stream lists the comments filtered by type and reference, archived
     * ones only when shown. Finding a record for editing uses the base query
     * without these filters.
     *
     * @return DataList<Comment>
     */
    protected function getQuery(): DataList
    {
        $list = parent::getQuery();
        if (!$this->isStream()) {
            return $list;
        }
        $list = $this->applyStreamFilters($list);
        if ($this->streamFeature('stream_archive') && !$this->showsArchived()) {
            $list = $list->filter('IsArchived', 0);
        }
        return $list;
    }

    public function isStream(): bool
    {
        return static::config()->get('display') === 'stream';
    }

    /**
     * Whether a stream feature (config stream_*) is on; always off in the
     * table display. References also count for the table display (form).
     */
    public function streamFeature(string $name): bool
    {
        if (!static::config()->get($name)) {
            return false;
        }
        return $name === 'stream_references' || $this->isStream();
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowTypes(): bool
    {
        return $this->streamFeature('stream_types');
    }

    /**
     * Type label on each comment: only when the comments of the record use more than
     * one type (with only memos the label says nothing).
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowTypeLabels(): bool
    {
        return $this->ShowTypes() && count($this->usedTypeIDs()) > 1;
    }

    /**
     * IDs of the comment types the comments of the record use.
     *
     * @return list<int>
     */
    private function usedTypeIDs(): array
    {
        $record = $this->commentRecord();
        return $record
            ? array_values(array_filter(array_map('intval', Comment::forRecord($record)->columnUnique('TypeID'))))
            : [];
    }

    /**
     * Title of each comment's record in front of its meta line: off here, for
     * subclasses whose stream shows the comments of several records.
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowRecordTitles(): bool
    {
        return false;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowReferences(): bool
    {
        return $this->streamFeature('stream_references') && $this->referenceOptions() !== [];
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowTasks(): bool
    {
        return $this->streamFeature('stream_tasks');
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowArchive(): bool
    {
        return $this->streamFeature('stream_archive');
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ShowPin(): bool
    {
        return $this->streamFeature('stream_pin');
    }

    public function showsArchived(): bool
    {
        return (bool) $this->getRequest()->getVar('archived');
    }

    public function showsDoneTasks(): bool
    {
        return (bool) $this->getRequest()->getVar('tasksdone');
    }

    /**
     * Filters of the stream from the query string: type=<catalog code>,
     * ref=<reference key>.
     *
     * @param DataList<Comment> $list
     * @return DataList<Comment>
     */
    protected function applyStreamFilters(DataList $list): DataList
    {
        $request = $this->getRequest();
        $type = (string) $request->getVar('type');
        if ($type !== '' && $this->streamFeature('stream_types')) {
            $entry = Catalogs::singleton()->all(Comment::TYPE_CATALOG)->find('Code', $type);
            $list = $list->filter('TypeID', $entry ? (int) $entry->ID : 0);
        }
        $ref = CommentReference::parseKey((string) $request->getVar('ref'));
        if ($ref && $this->streamFeature('stream_references')) {
            $list = $list->filter(['References.TargetClass' => $ref[0], 'References.TargetID' => $ref[1]]);
        }
        return $list;
    }

    /**
     * Tasks of the record (done ones only when shown), earliest date first.
     *
     * @return DataList<Task>
     */
    protected function recordTasks(): DataList
    {
        $record = $this->commentRecord();
        $list = $record ? Task::forRecord($record) : Task::get()->filter('ID', 0);
        return Task::dueOrder($this->showsDoneTasks() ? $list : $list->filter('IsDone', 0), true);
    }

    /**
     * The task area: one group per kind (to-dos, follow-ups, appointments)
     * with its tasks and a link to add one; groups without tasks are left
     * out.
     *
     * @return ArrayList<ArrayData>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TaskGroups(): ArrayList
    {
        $groups = ArrayList::create();
        if (!$this->ShowTasks()) {
            return $groups;
        }
        $tasks = $this->recordTasks();
        foreach (Task::kindTitles() as $kind => $title) {
            $items = $tasks->filter('Kind', $kind);
            if (!$items->exists()) {
                continue;
            }
            $groups->push(ArrayData::create([
                'Kind' => $kind,
                'Title' => $title,
                'Count' => $items->filter('IsDone', 0)->count(),
                'Items' => $items,
            ]));
        }
        return $groups;
    }

    /**
     * Buttons "+ To-do", "+ Follow-up", "+ Appointment".
     *
     * @return ArrayList<ArrayData>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TaskAddLinks(): ArrayList
    {
        $links = ArrayList::create();
        if (!$this->ShowTasks() || !$this->canEdit()) {
            return $links;
        }
        $icons = [Task::TODO => 'square-check', Task::FOLLOW_UP => 'alarm-clock', Task::APPOINTMENT => 'calendar'];
        foreach (Task::kindOptions() as $kind => $title) {
            $links->push(ArrayData::create([
                'Kind' => $kind,
                'Title' => $title,
                'Icon' => $icons[$kind],
                'Link' => $this->taskLink('add') . '?Kind=' . $kind,
            ]));
        }
        return $links;
    }

    /**
     * Number of done tasks of the record, for "Show N done".
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function DoneTaskCount(): int
    {
        $record = $this->commentRecord();
        return $record ? Task::forRecord($record)->filter('IsDone', 1)->count() : 0;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function DoneTasksToggleLink(): string
    {
        return $this->streamLink(['tasksdone' => $this->showsDoneTasks() ? null : '1']);
    }

    /**
     * Link of the record's TaskSubController (<segment>/tasks/<ID>/<action>).
     */
    public function taskLink(?string $action = null): string
    {
        return TaskSubController::create()
            ->setParentContext($this->parentController, $this->getParentID())
            ->Link($action);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TaskEditLink(int $id): string
    {
        return $this->taskLink('edit/' . $id);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TaskAddLinkFor(int $commentID): string
    {
        return $this->taskLink('add') . '?Kind=' . Task::FOLLOW_UP . '&CommentID=' . $commentID;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ToggleTaskLink(int $id): string
    {
        return $this->streamLink([], 'toggletask/' . $id);
    }

    /**
     * Request variables the links of the stream keep (filters); subclasses add their own.
     *
     * @return list<string>
     */
    protected function streamVarKeys(): array
    {
        return array_keys(array_filter([
            'type' => $this->streamFeature('stream_types'),
            'ref' => $this->streamFeature('stream_references'),
            'archived' => $this->streamFeature('stream_archive'),
            'tasksdone' => $this->streamFeature('stream_tasks'),
        ]));
    }

    /**
     * Chips before the type chips that narrow the stream, e.g. to a part of the record
     * (Title, Link, Active); none by default, for subclasses.
     *
     * @return ArrayList<ArrayData>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function StreamScopes(): ArrayList
    {
        return ArrayList::create();
    }

    /**
     * Link to the stream with the current filters, changed by $change (null
     * removes a parameter).
     *
     * @param array<string, string|null> $change
     */
    public function streamLink(array $change = [], ?string $action = null): string
    {
        $keep = $this->streamVarKeys();
        $vars = array_intersect_key($this->getRequest()->getVars(), array_flip($keep));
        foreach ($change as $key => $value) {
            if ($value === null || $value === '') {
                unset($vars[$key]);
            } else {
                $vars[$key] = $value;
            }
        }
        $query = http_build_query($vars);
        return $this->Link($action) . ($query !== '' ? '?' . $query : '');
    }

    /**
     * Filter chips: "All" and the active comment types; none when the comments use only
     * one type (nothing to filter), unless a type is chosen (the way back to "All").
     *
     * @return ArrayList<ArrayData>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TypeChips(): ArrayList
    {
        $chips = ArrayList::create();
        if (!$this->ShowTypes()) {
            return $chips;
        }
        $current = (string) $this->getRequest()->getVar('type');
        $chips->push(ArrayData::create([
            'Title' => _t(self::class . '.FILTER_ALL', 'All'),
            'Icon' => '',
            'Link' => $this->streamLink(['type' => null]),
            'Active' => $current === '',
        ]));
        // Only types the comments of this record use (and the chosen one)
        $used = $this->usedTypeIDs();
        foreach (Catalogs::singleton()->all(Comment::TYPE_CATALOG) as $entry) {
            $chosen = $current === (string) $entry->Code;
            if (!$chosen && !in_array((int) $entry->ID, $used, true)) {
                continue;
            }
            $chips->push(ArrayData::create([
                'Title' => $entry->getLabel(),
                'Icon' => (string) $entry->getField('Icon'),
                'Link' => $this->streamLink(['type' => (string) $entry->Code]),
                'Active' => $chosen,
            ]));
        }
        return $chips->count() > 2 || $current !== '' ? $chips : ArrayList::create();
    }

    /**
     * Options of the reference filter (the first one: all).
     *
     * @return ArrayList<ArrayData>
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ReferenceFilter(): ArrayList
    {
        $options = ArrayList::create();
        if (!$this->ShowReferences() || !$this->isStream()) {
            return $options;
        }
        $current = (string) $this->getRequest()->getVar('ref');
        $options->push(ArrayData::create([
            'Title' => $this->ReferencesTitle() . ': ' . _t(self::class . '.FILTER_ALL_REFERENCES', 'All'),
            'Link' => $this->streamLink(['ref' => null]),
            'Selected' => $current === '',
        ]));
        foreach ($this->referenceOptions() as $key => $target) {
            $options->push(ArrayData::create([
                'Title' => $target->getTitle(),
                'Link' => $this->streamLink(['ref' => $key]),
                'Selected' => $current === $key,
            ]));
        }
        return $options;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ReferencesTitle(): string
    {
        $record = $this->commentRecord();
        return $record ? Comment::referencesTitleFor($record) : '';
    }

    /**
     * Number of archived comments (stream filters applied), for "Show N archived".
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ArchivedCount(): int
    {
        $record = $this->commentRecord();
        return $record ? $this->applyStreamFilters(Comment::forRecord($record))->filter('IsArchived', 1)->count() : 0;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ArchivedToggleLink(): string
    {
        return $this->streamLink(['archived' => $this->showsArchived() ? null : '1']);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function EditLinkFor(int $id): string
    {
        return $this->Link('edit/' . $id);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function ToggleArchiveLink(int $id): string
    {
        return $this->streamLink([], 'togglearchive/' . $id);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function TogglePinLink(int $id): string
    {
        return $this->streamLink([], 'togglepin/' . $id);
    }

    /**
     * Records the comments may refer to (see Comment::referenceOptionsFor()).
     *
     * @return array<string, DataObject>
     */
    public function referenceOptions(): array
    {
        $record = $this->commentRecord();
        return $record && static::config()->get('stream_references') ? Comment::referenceOptionsFor($record) : [];
    }

    /**
     * Archives a comment or takes it back (POST with security token) and
     * returns the stream (HTMX) or goes back to the record.
     */
    public function togglearchive(HTTPRequest $request): HTTPResponse
    {
        return $this->changeComment($request, function (Comment $comment) {
            $comment->IsArchived = !$comment->IsArchived;
        });
    }

    /**
     * Pins a comment (marks it important) or unpins it.
     */
    public function togglepin(HTTPRequest $request): HTTPResponse
    {
        return $this->changeComment($request, function (Comment $comment) {
            $comment->Important = !$comment->Important;
        });
    }

    private function changeComment(HTTPRequest $request, callable $change): HTTPResponse
    {
        if (!$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400);
        }
        /** @var Comment|null $comment */
        $comment = $this->findRecord((int) $request->param('ID'), 'canEdit');
        if (!$comment) {
            return $this->httpError(404);
        }
        $change($comment);
        $comment->write();
        return $this->isHtmxRequest() ? $this->renderStream() : $this->redirect($this->afterSaveLink());
    }

    /**
     * Ticks a task of the record off or opens it again.
     */
    public function toggletask(HTTPRequest $request): HTTPResponse
    {
        if (!$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400);
        }
        $record = $this->commentRecord();
        $task = $record ? Task::forRecord($record)->byID((int) $request->param('ID')) : null;
        if (!$task instanceof Task || !$task->canEdit()) {
            return $this->httpError(404);
        }
        $task->IsDone = !$task->IsDone;
        $task->write();
        return $this->isHtmxRequest() ? $this->renderStream() : $this->redirect($this->afterSaveLink());
    }

    /**
     * In the stream the menu "⋯" has edit, "Add task" and delete (with a
     * question); pin and archive are buttons of their own. No "View": the
     * entry is shown in full. The table keeps the actions of the list.
     *
     * @return array<int, RowAction>
     */
    protected function defineRowActions(DataObject $record): array
    {
        if (!$this->isStream()) {
            return parent::defineRowActions($record);
        }
        if (!$this->canEdit()) {
            return [];
        }
        $actions = [
            RowAction::htmx(
                _t(FrontdeskController::class . '.ACTION_EDIT', 'Edit'),
                $this->Link('edit/' . $record->ID)
            )->withIcon('pencil'),
        ];
        if ($this->ShowTasks()) {
            $actions[] = RowAction::htmx(
                _t(self::class . '.ACTION_ADD_TASK', 'Add task'),
                $this->TaskAddLinkFor((int) $record->ID)
            )->withIcon('alarm-clock');
        }
        if ($record->canDelete()) {
            $actions[] = RowAction::delete($this->Link('delete/' . $record->ID));
        }
        return $actions;
    }

    /**
     * The comments as a stream for HTMX requests in stream display.
     *
     * @return mixed
     */
    public function index(HTTPRequest $request)
    {
        if ($this->isStream() && $this->isHtmxRequest() && !$this->isTab()) {
            return $this->renderStream();
        }
        return parent::index($request);
    }

    /**
     * Id of the form that deletes the selected comments.
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- template method
    public function StreamBulkForm(): string
    {
        return 'fdk-comment-bulk-' . $this->getParentID();
    }

    /**
     * Deletes the selected comments (ids[], POST with security token); only
     * those the member may delete.
     */
    public function deleteselected(HTTPRequest $request): HTTPResponse
    {
        if (!$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400);
        }
        $count = 0;
        foreach ((array) $request->postVar('ids') as $id) {
            $comment = $this->findRecord((int) $id, 'canDelete');
            if ($comment) {
                $this->beforeDelete($comment);
                $comment->delete();
                $this->afterDelete($comment);
                $count++;
            }
        }
        $message = _t(self::class . '.DELETED_COUNT', '{count} comments deleted.', ['count' => $count]);
        if ($this->isHtmxRequest()) {
            return $this->renderStream($message);
        }
        $this->flash($message);
        return $this->redirect($this->afterSaveLink());
    }

    /**
     * Archives the selected comments (ids[], POST with security token).
     */
    public function archiveselected(HTTPRequest $request): HTTPResponse
    {
        if (!$request->isPOST() || !SecurityToken::inst()->checkRequest($request)) {
            return $this->httpError(400);
        }
        $count = 0;
        foreach ((array) $request->postVar('ids') as $id) {
            /** @var Comment|null $comment */
            $comment = $this->findRecord((int) $id, 'canEdit');
            if ($comment && !$comment->IsArchived) {
                $comment->IsArchived = true;
                $comment->write();
                $count++;
            }
        }
        $message = _t(self::class . '.ARCHIVED_COUNT', '{count} comments archived.', ['count' => $count]);
        if ($this->isHtmxRequest()) {
            return $this->renderStream($message);
        }
        $this->flash($message);
        return $this->redirect($this->afterSaveLink());
    }

    protected function renderStream(string $message = ''): HTTPResponse
    {
        return $this->renderPartial('Atwx\\Flow\\Includes\\CommentStream', [
            'Items' => $this->getItems(),
            'Message' => $message,
        ]);
    }

    protected function defineColumns(): ColumnCollection
    {
        return FollowUpColumns::forComments();
    }

    /**
     * After saving: back to the page the form was opened from (BackURL, e.g.
     * a page of the work list), else the record.
     */
    protected function afterSaveLink(): string
    {
        $back = (string) $this->getRequest()->postVar('BackURL');
        return $back !== '' && \SilverStripe\Control\Director::is_site_url($back) ? $back : parent::afterSaveLink();
    }

    protected function formFields(FieldList $fields): FieldList
    {
        $fields = parent::formFields($fields);
        $back = (string) $this->getRequest()->getVar('BackURL');
        if ($back !== '' && \SilverStripe\Control\Director::is_site_url($back)) {
            $fields->push(HiddenField::create('BackURL', '', $back));
        }
        $fields->removeByName([
            'RecordID', 'RecordClass', 'Record', 'CreatedByID', 'LastEditedByID', 'ArchivedByID', 'ArchivedAt',
        ]);
        $labels = Comment::singleton()->fieldLabels();
        $fields->replaceField('Text', TextareaField::create('Text', $labels['Text'])
            ->setRows(5)
            ->setAttribute('maxlength', (string) Comment::config()->get('max_length')));
        $current = $this->currentRecordID() ? Comment::get()->byID($this->currentRecordID()) : null;
        if (!$current) {
            $fields->removeByName('IsArchived');
        }
        if ($this->isStream() && !static::config()->get('stream_types')) {
            $fields->removeByName('TypeID');
        }
        $references = $this->referenceOptions();
        if ($references) {
            $fields->push(CheckboxSetField::create(
                'FlowReferences',
                $this->ReferencesTitle(),
                array_map(fn (DataObject $target) => (string) $target->getTitle(), $references)
            )->setValue($current ? $current->referenceKeys() : []));
            $fields->push(HiddenField::create('FlowReferencesShown', '', '1'));
        }
        // Order: type, text, references, marks.
        $order = ['TypeID', 'Text', 'FlowReferences', 'Important', 'IsArchived'];
        foreach ($order as $name) {
            $field = $fields->dataFieldByName($name);
            if ($field) {
                $fields->removeByName($name);
                $fields->push($field);
            }
        }
        return $fields;
    }

    /**
     * The polymorphic relation needs the class of the record, too.
     *
     * @param array<string, mixed> $data
     */
    protected function beforeWrite(DataObject $item, array $data): void
    {
        parent::beforeWrite($item, $data);
        $record = $this->commentRecord();
        if (!$item->isInDB() && $record) {
            $item->setField('RecordClass', $record->ClassName);
            $item->setField('RecordID', $record->ID);
        }
    }

    /**
     * Saves the references chosen in the form (only offered ones).
     *
     * @param array<string, mixed> $data
     */
    protected function afterWrite(DataObject $item, array $data): void
    {
        parent::afterWrite($item, $data);
        if (!$item instanceof Comment || empty($data['FlowReferencesShown'])) {
            return;
        }
        $options = $this->referenceOptions();
        $keys = array_map('strval', (array) ($data['FlowReferences'] ?? []));
        $chosen = array_intersect_key($options, array_flip($keys));
        $item->setReferences($chosen);
    }
}
