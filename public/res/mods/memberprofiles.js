layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;

	function escapeHtml(str) {
		if (str === null || str === undefined) { return ''; }
		return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	form.verify({
		passwd: [/^[\S]{6,72}$/, '密码必须6到72位，除空格外的任意字符'],
		passwdnew: function(value){
			var passwd = $('#L_nowpass').val();
			if (value == passwd) {
				return '新密码与当前密码不能相同';
			}
		},
		repasswd: function(value){
			var passwd = $('#L_pass').val();
			if (value != passwd) {
				return '两次输入的密码不一致';
			}
		},
		qq: function(value){
			if (value != '' && !/^[0-9]{1,12}$/.test(value)) {
				return 'QQ号码仅限12位以内纯数字';
			}
		}
	});

	//修改资料
	form.on('submit(profiles)', function(data){

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/member/profiles/profilesajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res && (res.code == '1' || res.code === 1)) {
				layer.open({
					title: '提示',
					content: '基本信息修改成功',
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
				layer.msg(escapeHtml((res && res.msg) || '操作失败'), {icon: 2, time: 5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
		})
		.always(function() {
			layer.close(i);
		});

		return false;
	});

	//修改密码
	form.on('submit(pass)', function(data){

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/member/profiles/passwordajax',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res && (res.code == '1' || res.code === 1)) {
				layer.open({
					title: '提示',
					content: escapeHtml((res && res.msg) || '修改密码成功，请重新登录'),
					btn: ['确定'],
					yes: function(index, layero){
						layer.close(index);
						location.href = '/member/login/';
					},
					cancel: function(){
						location.href = '/member/login/';
						return false;
					}
				});
			} else {
				layer.msg(escapeHtml((res && res.msg) || '修改失败'), {icon: 2, time: 5000});
			}
		})
		.fail(function() {
			layer.msg('服务器连接失败，请联系管理员', {icon: 2, time: 5000});
		})
		.always(function() {
			layer.close(i);
		});

		return false;
	});

	exports('memberprofiles', null)
});
