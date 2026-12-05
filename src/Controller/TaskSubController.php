<?php

namespace Atwx\Flow\Controller;

use Atwx\Flow\Model\Comment;
use Atwx\Flow\Model\FlowRole;
use Atwx\Flow\Model\Task;
use Atwx\Flow\Model\Workflow;
use Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskSubController;
use Atwx\SilverstripeFrontdeskKit\Forms\RecordFieldNames;
use Atwx\SilverstripeFrontdeskKit\Table\ColumnCollection;
use SilverStripe\Control\Director;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * To-dos, follow-ups and appointments of a record: add (also for a comment,
 * ?CommentID=<ID>, and of a kind, ?Kind=followup), edit, delete. The comment stream shows them in
 * its task area; this controller has the forms. Reached at
 * <segment>/tasks/<record ID>, next to <segment>/comments/<record ID>.
 */
class TaskSubController extends FrontdeskSubController
{
    private static string $managed_model = Task::class;

    private static string $url_segment = 'tasks';

    private static string $title = 'Aufgaben';

    /**
     * The record the tasks belong to: where its comments are.
     */
    public function taskRecord(): ?DataObject
    {
        $comments = CommentSubController::create()->setParentContext($this->parentController, $this->getParentID());
        return $comments->commentRecord();
    }

    /**
     * @return DataList<Task>
     */
    protected function getBaseQuery(): DataList
    {
        $record = $this->taskRecord();
        return Task::dueOrder($record ? Task::forRecord($record) : Task::get()->filter('ID', 0));
    }

    protected function defineColumns(): ColumnCollection
    {
        return FollowUpColumns::forRecord();
    }

    /**
     * After saving: back to the page the form was opened from (BackURL, e.g.
     * a page of the work list), else the record.
     */
    protected function afterSaveLink(): string
    {
        $back = (string) ($this->getRequest()->postVar('BackURL') ?: $this->getRequest()->getVar('BackURL'));
        return $back !== '' && Director::is_site_url($back) ? $back : parent::afterSaveLink();
    }

    /**
     * The comment a new task is added to (?CommentID=<ID>, one of the record's).
     */
    protected function chosenComment(): ?Comment
    {
        $record = $this->taskRecord();
        $id = (int) $this->getRequest()->requestVar('CommentID');
        if (!$record || !$id) {
            return null;
        }
        $comment = Comment::forRecord($record)->byID($id);
        return $comment instanceof Comment ? $comment : null;
    }

    /**
     * Relations the form sets itself are not scaffolded: a dropdown of all
     * comments of the site (Comment) would be loaded first and run out of memory
     * with many comments. Here and not in the model's fdk_hidden_fields, where a
     * project's extension with its own list (e.g. [LegacyID]) replaces the entries.
     *
     * @return array<int, string>
     */
    protected function hiddenFields(DataObject $record): array
    {
        return array_values(array_unique(array_merge(
            parent::hiddenFields($record),
            RecordFieldNames::withRelationNames(['Comment', 'Rule', 'CreatedBy', 'LastEditedBy', 'DoneBy', 'DoneAt'])
        )));
    }

    protected function formFields(FieldList $fields): FieldList
    {
        $fields = parent::formFields($fields);
        $back = (string) $this->getRequest()->getVar('BackURL');
        if ($back !== '' && Director::is_site_url($back)) {
            $fields->push(HiddenField::create('BackURL', '', $back));
        }
        $fields->removeByName([
            'RecordID', 'RecordClass', 'Record', 'RuleID', 'CreatedByID', 'LastEditedByID', 'DoneByID', 'DoneAt',
            'CommentID', 'Comment',
        ]);
        $labels = Task::singleton()->fieldLabels();
        // The form loads the record's defaults first, then the GET parameters: ?Kind= wins
        $kind = (string) $this->getRequest()->getVar('Kind');
        $fields->replaceField('Kind', DropdownField::create('Kind', $labels['Kind'], Task::kindOptions())
            ->setValue(in_array($kind, Task::KINDS, true) ? $kind : Task::TODO));
        $current = $this->currentRecordID() ? Task::get()->byID($this->currentRecordID()) : null;
        $comment = $current && $current->CommentID ? $current->Comment() : $this->chosenComment();
        $text = TextareaField::create('Text', $labels['Text'])
            ->setRows(3)
            ->setAttribute('maxlength', (string) Task::config()->get('max_length'));
        if ($comment && $comment->exists()) {
            $fields->push(HiddenField::create('CommentID', '', $comment->ID));
            $fields->push(LiteralField::create('CommentNote', '<p class="fdk-task-comment text-sm">'
                . htmlspecialchars(_t(self::class . '.FOR_COMMENT', 'For the comment: {text}', [
                    'text' => $comment->getShortText(),
                ])) . '</p>'));
            $text->setDescription(_t(
                self::class . '.TEXT_OPTIONAL',
                'Optional: without a text the task shows the comment.'
            ));
        }
        $fields->replaceField('Text', $text);
        $member = DropdownField::create('MemberID', $labels['MemberID'], $this->memberOptions())->setEmptyString('–');
        if (!$current) {
            $member->setValue((int) Security::getCurrentUser()?->ID);
        }
        $fields->replaceField('MemberID', $member);
        // TimeField shows midnight when empty (and would save it): a plain time input stays empty.
        $fields->replaceField('DueTime', TextField::create('DueTime', $labels['DueTime'])->setInputType('time'));
        if (!$current) {
            $fields->removeByName('IsDone');
        }
        $order = ['Kind', 'CommentNote', 'Text', 'DueDate', 'DueTime', 'MemberID', 'IsDone'];
        foreach ($order as $name) {
            $field = $fields->fieldByName($name);
            if ($field) {
                $fields->removeByName($name);
                $fields->push($field);
            }
        }
        return $fields;
    }

    /**
     * The polymorphic relation needs the class of the record; the comment
     * only when it is one of the record's.
     *
     * @param array<string, mixed> $data
     */
    protected function beforeWrite(DataObject $item, array $data): void
    {
        parent::beforeWrite($item, $data);
        $record = $this->taskRecord();
        if (!$item->isInDB() && $record) {
            $item->setField('RecordClass', $record->ClassName);
            $item->setField('RecordID', $record->ID);
            $item->setField('CommentID', (int) $this->chosenComment()?->ID);
        }
    }

    /**
     * Members who may edit in the parent controller: the internal roles of the
     * workflow for case files, otherwise the members with the parent's edit
     * permission.
     *
     * @return array<int, string>
     */
    public function memberOptions(): array
    {
        $parent = $this->parentController;
        $workflow = Workflow::forClass((string) $parent?->getManagedModel());
        if ($workflow) {
            $groupIDs = FlowRole::get()
                ->filter(['WorkflowID' => $workflow->ID, 'IsExternal' => false])
                ->column('GroupID');
            $members = $groupIDs ? Member::get()->filter('Groups.ID', $groupIDs) : null;
        } else {
            $code = $parent ? $parent->getPermissionCode('EDIT') : '';
            $members = $code !== '' ? Permission::get_members_by_permission($code) : null;
        }
        $options = [];
        foreach ($members ?? [] as $member) {
            $options[(int) $member->ID] = (string) $member->getName();
        }
        asort($options);
        return $options;
    }
}
