layui.define(['layer', 'form', 'table'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;
	var table = layui.table;

	function escapeHtml(str) {
		return String(str == null ? '' : str).replace(/[&<>"']/g, function(s) {
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s];
		});
	}

	table.render({
		elem: '#table',
		url: '/'+ADMIN_DIR+'/email/ajax',
		page: true,
		cellMinWidth:60,
		cols: [[
			{field: 'id', title: 'ID', width:80},
			{field: 'sendmail', title: '邮箱账号'},
			{field: 'sendname', title: '发件人', minWidth:200},
			{field: 'protocol', title: '协议', width:100, align:'center'},
			{field: 'port', title: '端口', width:100, align:'center'},
			{field: 'isactive', title: '是否激活', width:100, templet: '#isactive',align:'center'},
			{field: 'opt', title: '操作', width:120, templet: '#opt',align:'center'}
		]]
	});

	var isEdit = ($('input[name="method"]').val() === 'edit');

	function syncProtocolFields(protocolVal) {
		if (protocolVal == 'smtp') {
			$(".smtp-input").show();
			$('#host').attr('lay-verify','required');
			$('#mailaddress').attr('lay-verify','required');
			$('#mailpassword').attr('lay-verify', isEdit ? '' : 'required');
			$('#port').attr('lay-verify','required');
		} else {
			$(".smtp-input").hide();
			$('#host').attr('lay-verify','');
			$('#mailaddress').attr('lay-verify','');
			$('#mailpassword').attr('lay-verify','');
			$('#port').attr('lay-verify','');
		}
	}

	syncProtocolFields($('#protocol option:selected').val() || $('#protocol').val() || 'smtp');

	form.on('select(protocol)', function(data){
		syncProtocolFields(data.value);
	});

	form.on('submit(email)', function(data){
		data.field.csrf_token = TOKEN;
		if (isEdit && data.field.mailpassword === '') {
			delete data.field.mailpassword;
		}
		var i = layer.load(2,{shade: [0.5,'#fff']});
		$.ajax({
			url: '/'+ADMIN_DIR+'/email/editajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				layer.open({
					title: '提示',
					content: '提交成功',
					btn: ['确定'],
					yes: function(index, layero){
						layer.close(index);
					    location.reload();
					},
					cancel: function(){
					    location.reload();
					}
				});
			} else {
				layer.msg(escapeHtml(res.msg),{icon:2,time:5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员',{icon:2,time:5000});
		})
		.always(function() {
			layer.close(i);
		});

		return false;
	});

	exports('adminemail',null)
});
