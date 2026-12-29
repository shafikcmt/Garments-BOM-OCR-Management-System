{{--
    The one Back button of the application, in the top bar of every page.

    It returns to the page the person came from (resources/js/modules/back-button.js).
    The link itself is where it goes when there is no such page, for example
    when the page was opened in a new tab:
      1. the page's own @section('back_url', route('…')), else
      2. the last linked step of its breadcrumb, else
      3. the dashboard.

    So a page never needs a Back button of its own; it only names its back_url.
    On a dashboard there is nothing above, so the button shows only when there
    is a page to return to.
--}}
@php
    $backTo = trim($__env->yieldContent('back_url')) ?: e((string) request()->attributes->get('back_url'));
    $isTopPage = $backTo === '' && request()->routeIs('*.dashboard');
@endphp
<a href="{!! $backTo ?: e(route('dashboard')) !!}" class="app-icon-btn app-icon-btn-labelled" id="appBack"
   aria-label="Back to the previous page" @if(request()->isMethod('GET')) data-can-refresh @endif @if($isTopPage) hidden @endif>
    <i class="bi bi-arrow-left" aria-hidden="true"></i><span class="app-icon-btn-text">Back</span>
</a>
