// 前端增强脚本：自动淡出提示、验证码刷新、后台实时预览等交互
document.addEventListener('DOMContentLoaded', function () {
    // 3 秒后自动淡出成功/信息提示
    document.querySelectorAll('.alert-success, .alert-info').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity 500ms ease, transform 500ms ease';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-8px)';
            setTimeout(function () { el.remove(); }, 500);
        }, 3000);
    });

    // 后台验证码：改设置实时刷新预览 + AJAX 测试验证（仅在设置页存在相关元素时生效）
    initCaptchaAdmin();
});

/* 图形验证码：点击图片或「换一张」按钮刷新（追加时间戳绕过浏览器缓存） */
function bustCaptcha(src) {
    var clean = String(src).replace(/[?&]_=\d+/, '');
    return clean + (clean.indexOf('?') > -1 ? '&' : '?') + '_=' + Date.now();
}
document.addEventListener('click', function (e) {
    if (!e.target || typeof e.target.closest !== 'function') {
        return;
    }
    // 直接点击验证码图片
    var img = e.target.closest('[data-captcha]');
    if (img) {
        e.preventDefault();
        img.src = bustCaptcha(img.getAttribute('src'));
        return;
    }
    // 点击「换一张」按钮：刷新所在预览区/表单内的验证码图
    var btn = e.target.closest('[data-captcha-refresh]');
    if (btn) {
        e.preventDefault();
        var scope = btn.closest('.captcha-preview') || btn.form || document;
        var target = scope.querySelector('[data-captcha]');
        if (target) {
            target.src = bustCaptcha(target.getAttribute('src'));
        }
    }
});

/* 后台站点设置页：验证码单模块交互 */
function initCaptchaAdmin() {
    var form = document.getElementById('captcha-config-form');
    var preview = document.getElementById('captcha-preview-img');
    if (!form || !preview) {
        return;
    }

    // 读取当前表单里的配置，拼成预览 URL 参数
    function currentParams() {
        var p = new URLSearchParams();
        p.set('preview', '1');
        var typeEl = form.querySelector('input[name="captcha_type"]:checked');
        if (typeEl) { p.set('type', typeEl.value); }
        var lenEl = form.querySelector('select[name="captcha_length"]');
        if (lenEl) { p.set('length', lenEl.value); }
        var distEl = form.querySelector('select[name="captcha_distortion"]');
        if (distEl) { p.set('distortion', distEl.value); }
        return p.toString();
    }
    function refreshPreview() {
        preview.src = preview.getAttribute('data-base') + '?' + currentParams() + '&_=' + Date.now();
    }

    // 改「验证类型 / 字符长度 / 扭曲度」立即刷新预览（无需保存）
    form.querySelectorAll(
        'input[name="captcha_type"], select[name="captcha_length"], select[name="captcha_distortion"]'
    ).forEach(function (el) {
        el.addEventListener('change', refreshPreview);
    });

    // 测试验证：AJAX 提交，结果内联显示，不刷新整页
    var testForm = document.getElementById('captcha-test-form');
    var testMsg = document.querySelector('.captcha-test-msg');
    if (testForm) {
        testForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var input = testForm.querySelector('input[name="captcha_test"]');
            var val = input ? input.value.trim() : '';
            if (!val) {
                showMsg('请输入图中内容', false);
                return;
            }
            var fd = new FormData();
            fd.append('captcha_test', val);
            fetch(preview.getAttribute('data-verify'), {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.ok) {
                        showMsg('验证通过，当前验证码配置工作正常。', true);
                    } else {
                        showMsg('验证失败，请核对图中内容后重试（点击「换一张」刷新）。', false);
                    }
                    if (input) { input.value = ''; }
                    refreshPreview(); // 换一张新的
                })
                .catch(function () {
                    showMsg('网络异常，请刷新页面后重试。', false);
                });
        });
    }
    function showMsg(text, ok) {
        if (!testMsg) { return; }
        testMsg.textContent = text;
        testMsg.className = 'captcha-test-msg' + (ok ? ' is-ok' : ' is-err');
    }
}
