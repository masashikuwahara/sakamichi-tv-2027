@if($suggestions)
<section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-sm">
    <h2 class="font-bold">予定表からの照合候補</h2>
    @if(!$suggestions['current'])
        <p class="text-amber-900">最新版の掲載内容と一致しません。変更履歴と出典を確認してください。</p>
    @else
        <p>予定日時　{{ $suggestions['time'] }} JST　／　番組表記　{{ $suggestions['title'] }}</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="space-y-1">
                <h3 class="font-semibold">氏名別の一致</h3>
                @forelse($suggestions['people'] as $person)
                    <p>{{ $person['name'] }}　{{ ['match'=>'1件','ambiguous'=>'複数一致・要確認','not_found'=>'一致なし'][$person['status']] }}</p>
                    @foreach($person['candidates'] as $id)
                        <a class="block text-blue-800 underline" href="{{ route('media.members.show',$id) }}" target="_blank" rel="noopener">#{{ $id }} {{ $suggestions['members'][$id]??'再確認' }}</a>
                    @endforeach
                @empty
                    <p>個人名の記載なし。本人は未特定です。</p>
                @endforelse
            </div>
            <div class="space-y-1">
                <h3 class="font-semibold">番組名・別名の一致</h3>
                @if(count($suggestions['programIds'])>1)<p class="text-amber-900">複数一致・要確認</p>@endif
                @forelse($suggestions['programs'] as $id=>$name)
                    <a class="block text-blue-800 underline" href="{{ route('media.programs.show',$id) }}" target="_blank" rel="noopener">#{{ $id }} {{ $name }}</a>
                @empty
                    <p>一致なし</p>
                @endforelse
            </div>
            <div class="space-y-1">
                <h3 class="font-semibold">番組・開始日時の一致</h3>
                @if(count($suggestions['episodeIds'])>1)<p class="text-amber-900">複数一致・要確認</p>@endif
                @forelse($suggestions['episodes'] as $episode)
                    <a class="block text-blue-800 underline" target="_blank" rel="noopener" href="{{ route('media.episodes.show',$episode->id) }}">放送回 #{{ $episode->id }}　{{ $suggestions['programs'][$episode->program_id]??'' }} {{ $episode->episode_no }} {{ $episode->title }}</a>
                @empty
                    <p>一致なし</p>
                @endforelse
            </div>
        </div>
        @if(count($suggestions['people'])>1)
            <p class="font-semibold text-amber-900">複数名の掲載です。1候補で採用できるのは1人です。ほかの出演者は別の候補で審査してください。</p>
        @endif
        <p class="text-xs text-slate-600">放送回は初回日時または局別の予定・実放送開始日時で照合しています。予定表だけでは出演を確定できません。</p>
    @endif
</section>
@endif
