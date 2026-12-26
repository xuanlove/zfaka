layui.define(['layer', 'table', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var table = layui.table;
	var form = layui.form;

	function escapeHtml(str) {
		return String(str == null ? '' : str).replace(/[&<>"']/g, function(s) {
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s];
		});
	}

	table.render({
		elem: '#table',
		url: '/'+ADMIN_DIR+'/emailqueue/ajax',
		page: true,
		cellMinWidth:60,
		cols: [[
			{type: 'checkbox', fixed: 'left'},
			{field: 'id', title: 'ID', width:80},
			{field: 'status', title: '状态', width:80, templet: '#status',align:'center'},
			{field: 'email', title: '收件人', minWidth:160},
			{field: 'subject', title: '主题', minWidth:160},
			{field: 'sendtime', title: '发送时间', width:200, templet: '#sendtime',align:'center'},
			{field: 'opt', title: '操作', templet: '#opt',align:'center',fixed: 'right', width: 160}
		]]
	});
    form.on('submit(search)', function(data){
        table.reload('table', {
            url: '/'+ADMIN_DIR+'/emailqueue/ajax',
            where: data.field
        });
        return false;
    });

	table.on('tool(table)', function(obj){
		var data = obj.data;
		if(obj.event === 'detail'){
			layer.open({
				type: 1,
				title: '发送结果',
				area: ['520px', 'auto'],
				content: '<div style="padding:20px;line-height:1.6;word-break:break-all;">失败原因：' + escapeHtml(data.sendresult ? data.sendresult : '暂无记录') + '</div>'
			});
		}
	});

    $('#deleteALL').on('click',function () {
        var checkStatus = table.checkStatus('table');
        var data=checkStatus.data;
		var ids=[];
		for(var i in data){
			ids.push(data[i].id);
		}
		if(ids.length>0){
			layer.confirm('确认删除选中消息吗？', function(index) {
				layer.close(index);
				var param = {'ids': ids};
				$.ajax({
					url: '/'+ADMIN_DIR+'/emailqueue/delete',
					dataType: 'json',
					data: {'id': JSON.stringify(param),'csrf_token':TOKEN},
					type: "POST"
				})
				.done(function (res) {
					if (res.code == 1) {
						layer.msg(escapeHtml(res.msg), {icon: 1}, function(){ location.reload(); });
					} else {
						layer.msg(escapeHtml(res.msg), {icon: 2});
					}
				});
			});
		}else{
			layer.msg('请选中需要删除的消息',{icon: 2});
		}
	});
	exports('adminemailqueue',null)
});
