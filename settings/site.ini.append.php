<?php /* #?ini charset="utf-8"?

[TemplateSettings]
ExtensionAutoloadPath[]=explayouts

[Event]
Listeners[]=response/output@ExplBlockDebug::output
# A layout draft attached to a page (service attachToNode) is published with the page when the page is visible;
# explayouts.ini [ServiceSettings] PublishWithContent switches it off. Pending collection items get their node.
Listeners[]=content/publish@expLayoutsContentPublishListener::published
# Showing a hidden page publishes the layout drafts attached to it and to the nodes below it that became visible.
Listeners[]=content/hide@expLayoutsContentPublishListener::shown

# Clears the layout caches of this server when a layout was changed on another server or by an Exponential Platform with
# the same database: explayouts.ini [ServerSyncSettings].
Listeners[]=request/input@expLayoutsServerSync::check

# [Event] Listeners[] is attached to web requests only: a release resumed by the workflow cronjob part (a reviewed
# release) shows the page on the command line, where the runnable listeners are attached.
[RunnableSettings]
Listeners[]=content/hide@expLayoutsContentPublishListener::shown

# The address explayouts/check_changes tells nothing and takes nothing: another application calls it without signing in.
[RoleSettings]
PolicyOmitList[]=explayouts/check_changes

[RegionalSettings]
TranslationExtensions[]=explayouts

*/ ?>
