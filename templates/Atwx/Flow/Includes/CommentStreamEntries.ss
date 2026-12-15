<%-- Comments as a stream: type, meta line, text, references, tasks of the comment;
     pinned ones highlighted. $BulkForm: id of the form the checkboxes belong to (empty:
     no checkboxes). $WithButtons: buttons to pin and archive (CommentSubController).
     $WithRecordLink: link to the record (work list). $Top.ShowRecordTitles: the title of
     the entry's record in front of the meta line (a stream over several records). --%>
<div class="fdk-comment-stream flex flex-col gap-2">
    <% loop $Top.ItemRows %>
    <article id="fdk-row-$ID" class="fdk-comment card card-sm bg-base-100 shadow-sm<% if $Record.StreamHighlight %> fdk-comment-highlight border-l-4 border-primary<% end_if %><% if $Record.IsArchived %> opacity-70<% end_if %>">
        <div class="card-body flex-row gap-3 items-start">
            <% if $Up.BulkForm %>
            <input type="checkbox" class="fdk-comment-select checkbox checkbox-sm mt-1" name="ids[]" value="$ID" form="$Up.BulkForm"
                   aria-label="<%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.LABEL_SELECT_RECORD 'Select record' %> $ID">
            <% end_if %>
            <div class="flex-1 min-w-0">
                <% if $Top.ShowTypeLabels && $Record.TypeLabel %>
                <span class="fdk-comment-type badge badge-sm badge-ghost gap-1 mb-1"><% if $Record.TypeIcon %><i data-lucide="$Record.TypeIcon" class="size-3" aria-hidden="true"></i><% end_if %>$Record.TypeLabel</span>
                <% end_if %>
                <p class="text-xs text-base-content/60"><% if $Top.ShowRecordTitles && $Record.RecordTitle %><span class="fdk-comment-record font-semibold text-base-content">$Record.RecordTitle</span> · <% end_if %><% if $Record.IsArchived %><span class="badge badge-xs badge-ghost me-1"><%t Atwx\Flow\Model\Comment.ARCHIVED 'archived' %></span><% end_if %><% if $Top.ShowTypes %>$Record.StreamMetaWithoutType<% else %>$Record.StreamMeta<% end_if %><% if $Record.EditedByNote %> <span class="italic">· $Record.EditedByNote</span><% end_if %></p>
                <p class="whitespace-normal break-words">$Record.TextHtml</p>
                <% if $Top.ShowReferences && $Record.ReferenceTitles %>
                <p class="fdk-comment-references flex flex-wrap gap-1 mt-1"><% loop $Record.ReferenceTitles %><span class="badge badge-sm badge-outline">$Title</span><% end_loop %></p>
                <% end_if %>
                <% if $Record.TaskList %>
                <p class="fdk-comment-tasks flex flex-wrap gap-1 mt-1"><% loop $Record.TaskList %><span class="badge badge-sm gap-1<% if $IsDone %> badge-ghost line-through<% else_if $isOverdue %> badge-error badge-soft<% else %> badge-info badge-soft<% end_if %>"><i data-lucide="$KindIcon" class="size-3" aria-hidden="true"></i>$BadgeLine</span><% end_loop %></p>
                <% end_if %>
                <% if $Up.WithRecordLink && $Record.RecordLink %>
                <p class="text-sm mt-1"><a href="$Record.RecordLink" class="link link-primary">$Record.RecordTitle</a></p>
                <% end_if %>
            </div>
            <div class="shrink-0 flex items-center gap-0.5">
                <% if $Up.WithButtons %>
                <% if $Top.ShowPin %>
                <button type="button" class="fdk-comment-pin btn btn-ghost btn-sm btn-square<% if $Record.Important %> text-primary<% end_if %>"
                        aria-pressed="<% if $Record.Important %>true<% else %>false<% end_if %>"
                        title="<% if $Record.Important %><%t Atwx\Flow\Controller\CommentSubController.UNPIN 'Unpin' %><% else %><%t Atwx\Flow\Controller\CommentSubController.PIN 'Pin (important)' %><% end_if %>"
                        aria-label="<%t Atwx\Flow\Controller\CommentSubController.PIN 'Pin (important)' %>"
                        hx-post="$Top.TogglePinLink($ID)" hx-target="$Top.HtmxTarget" hx-swap="innerHTML"
                        hx-vals='{"SecurityID": "$Top.SecurityTokenValue"}'><i data-lucide="pin" class="size-4<% if $Record.Important %> fill-current<% end_if %>" aria-hidden="true"></i></button>
                <% end_if %>
                <% if $Top.ShowArchive %>
                <button type="button" class="fdk-comment-archive btn btn-ghost btn-sm btn-square"
                        title="<% if $Record.IsArchived %><%t Atwx\Flow\Controller\CommentSubController.UNARCHIVE 'Restore' %><% else %><%t Atwx\Flow\Controller\CommentSubController.ARCHIVE 'Archive' %><% end_if %>"
                        aria-label="<% if $Record.IsArchived %><%t Atwx\Flow\Controller\CommentSubController.UNARCHIVE 'Restore' %><% else %><%t Atwx\Flow\Controller\CommentSubController.ARCHIVE 'Archive' %><% end_if %>"
                        hx-post="$Top.ToggleArchiveLink($ID)" hx-target="$Top.HtmxTarget" hx-swap="innerHTML"
                        hx-vals='{"SecurityID": "$Top.SecurityTokenValue"}'><i data-lucide="<% if $Record.IsArchived %>undo-2<% else %>archive<% end_if %>" class="size-4" aria-hidden="true"></i></button>
                <% end_if %>
                <% end_if %>
                <% include Atwx\\SilverstripeFrontdeskKit\\Includes\\RowActions Actions=$RowActions %>
            </div>
        </div>
    </article>
    <% end_loop %>
    <% if not $Top.ItemRows %>
    <p class="text-base-content/50 py-4"><%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.NO_RECORDS 'No records found.' %></p>
    <% end_if %>
</div>
