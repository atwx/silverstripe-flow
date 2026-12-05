<%-- Follow-ups, to-dos and appointments as a stream, each with its record. --%>
<p class="fdk-count">
    $Items.TotalItems <%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.LABEL_RECORDS 'records' %>
    <% if $FilterIsActive %>– <a href="$Link" class="link link-primary"><%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.ACTION_CLEAR_FILTERS 'Clear filters' %></a><% end_if %>
</p>
<div class="fdk-comment-stream flex flex-col gap-2">
    <% loop $Top.ItemRows %>
    <article id="fdk-row-$ID" class="fdk-comment fdk-task-entry card card-sm bg-base-100 shadow-sm<% if $Record.isOverdue %> border-l-4 border-error<% end_if %>">
        <div class="card-body flex-row gap-3 items-start">
            <% if $Top.BulkActions.Count %>
            <input type="checkbox" class="checkbox checkbox-sm mt-1" name="ids[]" value="$ID" form="fdk-bulk-form"
                   aria-label="<%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.LABEL_SELECT_RECORD 'Select record' %> $ID">
            <% end_if %>
            <div class="flex-1 min-w-0">
                <p class="text-xs text-base-content/60">$Record.StreamMeta<% if $Record.EditedByNote %> <span class="italic">· $Record.EditedByNote</span><% end_if %></p>
                <% if $Record.DueLabel %><p class="text-sm font-semibold<% if $Record.isOverdue %> text-error<% end_if %>">$Record.DueLabel</p><% end_if %>
                <p class="whitespace-normal break-words"><strong>$Record.StreamLead</strong> $Record.TextHtml</p>
                <% if $Record.RecordLink %>
                <p class="text-sm mt-1"><a href="$Record.RecordLink" class="link link-primary">$Record.RecordTitle</a></p>
                <% end_if %>
            </div>
        </div>
    </article>
    <% end_loop %>
    <% if not $Top.ItemRows %>
    <p class="text-base-content/50 py-4"><%t Atwx\SilverstripeFrontdeskKit\Controller\FrontdeskController.NO_RECORDS 'No records found.' %></p>
    <% end_if %>
</div>
<% include Atwx\\SilverstripeFrontdeskKit\\Includes\\Pagination ItemList=$Items %>
