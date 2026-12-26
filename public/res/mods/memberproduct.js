layui.define(['layer', 'table', 'base64'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var table = layui.table;

	function escapeHtml(str) {
		if (str === null || str === undefined) { return ''; }
		return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	table.render({
		id: 'memberProductTable',
		elem: '#order',
		url: '/member/product/ajax',
		page: true,
		cellMinWidth: 60,
		cols: [[
			{field: 'id', title: 'ID', width: 80},
			{field: 'productname', title: '订单名称', minWidth: 200},
			{field: 'price', title: '单价', width: 80},
			{field: 'number', title: '数量', width: 80},
			{field: 'money', title: '金额', width: 80},
			{field: 'addtime', title: '下单时间', width: 150, templet: '#addtime', align: 'center'},
			{field: 'status', title: '状态', templet: '#status', width: 80},
			{field: 'opt', title: '操作', templet: '#opt', width: 120}
		]]
	});

	table.on('tool(orderTable)', function(obj) {
		var layEvent = obj.event;
		if (layEvent === 'del') {
			var id = parseInt(obj.data.id, 10) || 0;
			layer.confirm('真的要删除该记录吗？', function(index) {
				layer.close(index);
				var loading = layer.load(2);
				$.ajax({
					url: '/member/product/delete/',
					type: 'POST',
					dataType: 'json',
					data: { id: id, ids: [id], csrf_token: TOKEN }
				})
				.done(function(res) {
					if (res && (res.code == '1' || res.code === 1)) {
						obj.del();
						layer.msg(escapeHtml(res.msg || '删除成功'), {icon: 1});
					} else {
						layer.msg(escapeHtml((res && res.msg) || '删除失败'), {icon: 2});
					}
				})
				.fail(function() {
					layer.msg('服务器连接失败，请稍后再试', {icon: 2});
				})
				.always(function() {
					layer.close(loading);
				});
			});
		}
	});

	exports('memberproduct', null)
});
