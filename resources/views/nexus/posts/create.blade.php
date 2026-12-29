@if($topic->readonly) 
  <div class="alert alert-warning" role="alert">
      <p>{!!__('nexus.topic.closed.moderator')!!}</p>
  </div>
@endif 

{{-- hidden while a post on the page is being edited (resources/js/modules/postEditing.js) --}}
<div id="new-post">
    @livewire('post-compose', ['topic' => $topic, 'reply' => $replyingTo])
</div>



