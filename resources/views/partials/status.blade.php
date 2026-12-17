<span class="tag {{ $poll->status }}">{{ ['draft' => 'Черновик', 'published' => 'Опубликован', 'closed' => 'Закрыт'][$poll->status] }}</span>
@if($poll->trashed()) <span class="tag closed">Удалён</span> @endif
