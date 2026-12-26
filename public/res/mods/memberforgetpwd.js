layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;

	function escapeHtml(str) {
		if (str === null || str === undefined) { return ''; }
		return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	$('.loadcode').on('click', function(event) {
		event.preventDefault();
		$(this).attr('src', '/Captcha?t=forgetpwd&n=' + Math.random());
	});

	form.verify({
		passwd: [/^[\S]{6,72}$/, '密码必须6到72位，除空格外的任意字符'],
		repasswd: function(value){
			var passwd = $('#L_pass').val();
			if (value != passwd) {
				return '两次输入的密码不一致';
			}
		},
		vercode: [/^[0-9a-zA-Z]{4}$/, '图形验证码错误']
	});

	form.on('submit(forgetpwd)', function(data){
		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/member/forgetpwd/ajax/',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res && (res.code == '1' || res.code === 1)) {
				$('.layui-tab-item.layui-show').removeClass('layui-show').siblings().addClass('layui-show');
			} else {
				$('.loadcode').attr('src', '/Captcha?t=forgetpwd&n=' + Math.random());
				layer.msg(escapeHtml((res && res.msg) || '提交失败'), {icon: 2, time: 5000});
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

	form.on('submit(reset)', function(data){

		data.field.csrf_token = TOKEN;
		var i = layer.load(2, {shade: [0.5, '#fff']});
		$.ajax({
			url: '/member/forgetpwd/resetajax/',
			type: 'POST',
			dataType: 'json',
			data: data.field
		})
		.done(function(res) {
			if (res && (res.code == '1' || res.code === 1)) {
				layer.open({
					title: '提示',
					content: escapeHtml((res && res.msg) || '密码已修改成功！'),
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
				layer.msg(escapeHtml((res && res.msg) || '重置失败'), {icon: 2, time: 5000});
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

	exports('memberforgetpwd', null)
});
