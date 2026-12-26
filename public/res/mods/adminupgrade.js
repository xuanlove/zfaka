layui.define(['layer', 'form'], function(exports){
	var $ = layui.jquery;
	var layer = layui.layer;
	var form = layui.form;

	function escapeHtml(str) {
		return String(str == null ? '' : str).replace(/[&<>"']/g, function(s) {
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s];
		});
	}

    function download() {
		var i = layer.load(2,{shade: [0.5,'#fff']});
        $.ajax({
            type: "POST",
            dataType: "json",
            url: '/'+ADMIN_DIR+'/upgrade/getremotefile',
            timeout: 180000,
            data: {"csrf_token": TOKEN,'method':"download"},
            success: function (res) {
				if (res.code == '1') {
					layer.msg(escapeHtml(res.msg || '文件更新完成，即将跳转数据库升级'), {icon: 1}, function(){
						location.href = '/install/upgrade';
					});
					setTimeout(function(){ location.href = '/install/upgrade'; }, 2000);
				}else{
					layer.msg(escapeHtml(res.msg),{icon:2,time:5000});
				}
            },
			error: function(xhr, status){
				layer.msg(status === 'timeout' ? '请求超时，请稍后刷新页面检查版本状态' : '升级请求失败，请稍后重试',{icon:2,time:5000});
			},
			complete: function(){
				layer.close(i);
			}
        });
    }

	form.on('submit(download)', function(data){
		download();
		return false;
	});
	exports('adminupgrade',null)
});
