layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;

	function escapeHtml(str) {
		return String(str == null ? '' : str).replace(/[&<>"']/g, function(s) {
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s];
		});
	}

	function goLogin() {
		location.href = '/' + ADMIN_DIR + '/login';
	}

	form.verify({
		passwd: [/^[\s\S]{6,72}$/,'密码必须6到72位'],
		passwdnew: function(value){
			var passwd = $('#L_nowpass').val();
			if (value==passwd) {
				return '新密码与当前密码不能相同';
			}
		},
		repasswd: function(value){
			var passwd = $('#L_pass').val();
			if (value!=passwd) {
				return '两次输入的密码不一致';
			}
		}
	});

	form.on('submit(email)', function(data){
		data.field.csrf_token = TOKEN;
		var i = layer.load(2,{shade: [0.5,'#fff']});
		$.ajax({
			url: '/'+ADMIN_DIR+'/profiles/profilesajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				layer.open({
					title: '提示',
					content: escapeHtml(res.msg),
					btn: ['确定'],
					yes: function(index, layero){
						layer.close(index);
					    goLogin();
					},
					cancel: function(){
					    goLogin();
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

	form.on('submit(pass)', function(data){
		data.field.csrf_token = TOKEN;
		var i = layer.load(2,{shade: [0.5,'#fff']});
		$.ajax({
			url: '/'+ADMIN_DIR+'/profiles/passwordajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res.code == '1') {
				layer.open({
					title: '提示',
					content: escapeHtml(res.msg),
					btn: ['确定'],
					yes: function(index, layero){
						layer.close(index);
					    goLogin();
					},
					cancel: function(){
					    goLogin();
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

	exports('adminprofiles',null)
});
