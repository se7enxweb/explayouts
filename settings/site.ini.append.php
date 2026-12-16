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

# [Event] Listeners[] is attached to web requests only: a release resumed by the workflow cronjob part (a reviewed
# release) shows the page on the command line, where the runnable listeners are attached.
[RunnableSettings]
Listeners[]=content/hide@expLayoutsContentPublishListener::shown

[RegionalSettings]
TranslationExtensions[]=explayouts

*/ ?>
