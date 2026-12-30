<tr>
    <td><strong>
        <x-profile-link :user="$comment->author" />
    </strong>
</td>
<td class="text-break comment">    
    {{$comment->text}}
</td>
</tr>