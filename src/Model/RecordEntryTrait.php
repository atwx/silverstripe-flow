<?php

namespace Atwx\Flow\Model;

use Atwx\Flow\Controller\FollowUpController;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * What comments and tasks share: they belong to any record (polymorphic
 * has_one Record), keep their author when someone else edits them, link to
 * their record and are visible to members who may view the record.
 *
 * Needs the has_one relations Record, CreatedBy and LastEditedBy.
 */
trait RecordEntryTrait
{
    /**
     * The author: who created the entry (else who edited it last, for entries
     * without an author, e.g. from imports).
     */
    public function getAuthor(): ?Member
    {
        if ($this->CreatedByID && $this->CreatedBy()->exists()) {
            return $this->CreatedBy();
        }
        return $this->LastEditedByID && $this->LastEditedBy()->exists() ? $this->LastEditedBy() : null;
    }

    /**
     * "bearbeitet von Kai Klein" when someone other than the author edited
     * the entry, else "".
     */
    public function getEditedByNote(): string
    {
        $author = $this->getAuthor();
        $editor = $this->LastEditedByID ? $this->LastEditedBy() : null;
        if (!$editor || !$editor->exists() || ($author && (int) $author->ID === (int) $editor->ID)) {
            return '';
        }
        return _t(Comment::class . '.EDITED_BY', 'edited by {name}', ['name' => $editor->getName()]);
    }

    /**
     * "13.11.2026 // Olga Organisation": date of the entry and its author.
     */
    public function getStreamMetaWithoutType(): string
    {
        $parts = [date('d.m.Y', (int) strtotime((string) $this->Created))];
        $author = $this->getAuthor();
        if ($author) {
            $parts[] = $author->getName();
        }
        return implode(' // ', $parts);
    }

    /**
     * Link to the record of the entry, "" when no list shows it.
     */
    public function getRecordLink(): string
    {
        $record = $this->Record();
        return $record->exists() ? (string) FollowUpController::recordLink($record) : '';
    }

    public function getRecordTitle(): string
    {
        $record = $this->Record();
        return $record->exists() ? (string) $record->getTitle() : '';
    }

    /**
     * Author on creation, last editor on later changes.
     */
    protected function stampAuthor(): void
    {
        $me = (int) Security::getCurrentUser()?->ID;
        if (!$this->isInDB()) {
            if (!$this->CreatedByID) {
                $this->CreatedByID = $me;
            }
        } elseif ($me && $this->isChanged()) {
            $this->LastEditedByID = $me;
        }
    }

    /**
     * Escaped text with its line breaks.
     */
    protected static function plainTextHtml(string $text): DBHTMLText
    {
        return DBHTMLText::create()->setValue(nl2br(htmlspecialchars($text), false));
    }

    /**
     * Visible to members who may view the record: through the controller that
     * manages its class (or the record's own permission), never without login.
     */
    public function canView($member = null): bool
    {
        $member = $member ?? Security::getCurrentUser();
        if (!$member) {
            return false;
        }
        $record = $this->Record();
        if (!$record->exists()) {
            return false;
        }
        $controller = FollowUpController::recordControllerFor($record::class);
        return $controller ? $controller->canView($member) : $record->canView($member);
    }

    public function canEdit($member = null): bool
    {
        return $this->canView($member);
    }

    public function canDelete($member = null): bool
    {
        return $this->canView($member);
    }

    /**
     * @param mixed $member
     * @param array<string, mixed> $context
     */
    public function canCreate($member = null, $context = []): bool
    {
        return (bool) ($member ?? Security::getCurrentUser());
    }
}
