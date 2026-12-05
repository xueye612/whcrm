<template>
  <div
    :class="{ 'login-wrapper--mobile': isMobileClient }"
    class="login-wrapper">
    <div class="top-nav">
      <img
        src="~@/assets/logo_white.png"
        alt="">
    </div>
    <div class="container">
      <div class="left">
        <h1 class="title">
          企业“销售+管理”全流程
        </h1>
        <h2 class="mini-title">
          客户关系管理的前沿创新
        </h2>
        <div class="desc"/>
        <img
          src="~@/assets/login/main_pic.png"
          alt=""
          class="main-pic">
      </div>
      <div class="right">
        <div class="login-main-content">
          <div class="logo-box">
            {{ titleMap[activeCom] }}
          </div>

          <component
            :is="activeCom"
            :mobile="isMobileClient"/>

          <div v-if="!isMobileClient" class="use-tip">
            <div>
              <span class="text">建议使用</span>
              <img src="~@/assets/login/chrome.png" alt="" class="icon">
              <span class="text">Chrome、</span>
              <img src="~@/assets/login/firefox.png" alt="" class="icon">
              <span class="text">火狐、</span>
              <img src="~@/assets/login/safari.png" alt="" class="icon">
              <span class="text">Safari浏览器</span>
            </div>
            <div>
              <span class="text">或</span>
              <img src="~@/assets/login/360.png" alt="" class="icon">
              <span class="text">360、</span>
              <img src="~@/assets/login/sougou.png" alt="" class="icon">
              <span class="text">搜狗、</span>
              <img src="~@/assets/login/qq.png" alt="" class="icon">
              <span class="text">QQ等浏览器</span>
              <img src="~@/assets/login/fast.png" alt="" class="icon">
              <span class="text">极速模式</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import LoginByPwd from './component/LoginByPwd'
import { isMobileClient } from '@/utils/mobileClient'
import { bindMobileViewport } from '@/utils/mobileViewport'

export default {
  name: 'Login',
  components: {
    LoginByPwd
  },
  data() {
    return {
      activeCom: 'LoginByPwd',
      isMobileClient: false,
      titleMap: {
        LoginByPwd: '欢迎登录'
      }
    }
  },
  created() {
    this.syncMobileLoginClass()
    if (typeof window !== 'undefined') {
      window.addEventListener('resize', this.syncMobileLoginClass)
    }
  },
  mounted() {
    this.unbindViewport = bindMobileViewport(this.$el, () => this.isMobileClient)
  },
  beforeDestroy() {
    this.unbindViewport()
    if (typeof window !== 'undefined') {
      window.removeEventListener('resize', this.syncMobileLoginClass)
    }
    const app = document.getElementById('app')
    if (app) app.classList.remove('is-mobile-login')
  },
  methods: {
    syncMobileLoginClass() {
      this.isMobileClient = isMobileClient()
      const app = document.getElementById('app')
      if (app) {
        app.classList.toggle('is-mobile-login', this.isMobileClient)
        if (this.isMobileClient) {
          app.style.minWidth = ''
          app.style.minHeight = ''
        }
      }
    }
  }
}
</script>

<style scoped lang="scss">
@import 'index';

.login-wrapper {
  position: relative;
  width: 100%;
  height: 100%;
  background: url('~@/assets/login/bg.png') center no-repeat;
  background-size: cover;
  display: flex;
  flex-direction: column;
  overflow: auto;

  &.login-wrapper--mobile {
    position: fixed;
    top: var(--mvy, 0px);
    left: var(--mvx, 0px);
    max-width: var(--mvw, 100%);
    height: var(--mvh, 100%);
    padding: env(safe-area-inset-top, 0px) env(safe-area-inset-right, 0px) env(safe-area-inset-bottom, 0px) env(safe-area-inset-left, 0px);
    overflow-y: auto;
    overflow-x: hidden;
    scroll-padding: 12px 0;

    .container {
      flex: 0 0 auto;
      margin-top: 0;
      padding: 12px;
      align-items: stretch;
      overflow: visible;
    }

    .left {
      display: none;
    }

    .right {
      width: 100%;
      max-width: 420px;
      margin: 0 auto;
      padding-top: 0;
    }

    .login-main-content {
      height: auto;
      padding-bottom: 16px;
    }

    .top-nav {
      flex-shrink: 0;
      padding: 16px 12px 0;
    }
  }

  .top-nav {
    width: 100%;
    padding: 23px 2.8% 0;
    display: flex;
    img {
      width: 164px;
      height: 50px;
    }
    // @media screen and (max-width: 1550px) {
    //   padding: 23px 2.8% 0;
    //   img {
    //     width: 118px;
    //     height: 36px;
    //   }
    // }
  }

  .container {
    width: 100%;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: auto;
    margin-top: -42px;
    .left {
      .title {
        font-size: 38px;
        font-weight: normal;
        color: white;
        letter-spacing: 3px;
        margin-top: 10px;
        margin-left: 34px;
        margin-bottom: 20px;
        @media screen and (max-width: 1550px) {
          font-size: 32px;
          margin-top: 0;
          margin-bottom: 15px;
        }
      }
      .mini-title {
        font-size: 28px;
        font-weight: normal;
        color: white;
        margin-bottom: 12px;
        margin-left: 34px;
        @media screen and (max-width: 1550px) {
          font-size: 18px;
          margin-bottom: 6px;
        }
      }
      .desc {
        font-size: 16px;
        color: white;
        line-height: 1.5;
        margin-left: 34px;
        @media screen and (max-width: 1550px) {
          font-size: 14px;
        }
      }
      .register-btn {
        width: 120px;
        height: 48px;
        font-size: 18px;
        text-align: center;
        line-height: 48px;
        color: #394af3;
        background-color: white;
        border-radius: $xr-border-radius-base;
        cursor: pointer;
        margin: 15px 0 15px 34px;
        @media screen and (max-width: 1550px) {
          width: 100px;
          height: 40px;
          font-size: 16px;
          line-height: 40px;
          border-radius: 4px;
          margin: 10px 0 10px 50px;
        }
      }
      .main-pic {
        width: 560px;
        margin-bottom: 20px;
        margin-top: 50px;
        margin-left: -20px;
        @media screen and (max-width: 1550px) {
          width: 500px;
          // margin-top: 10px;
          // margin-left: -20px;
          // margin-bottom: 20px;
        }
      }
      .download-group {
        width: 100%;
        overflow: hidden;
        .download-item {
          float: left;
          border-radius: 22px;
          background-color: #2b5db9;
          text-align: center;
          cursor: pointer;
          margin-right: 20px;
          padding: 8px 16px;
          .icon {
            width: 30px;
            height: 30px;
            vertical-align: middle;
            margin-right: 10px;
          }
          .text {
            font-size: 14px;
            color: white;
            vertical-align: middle;
          }
          @media screen and (max-width: 1550px) {
            border-radius: 18px;
            margin-right: 15px;
            padding: 7px 12px;
            .icon {
              width: 22px;
              height: 22px;
              vertical-align: middle;
              margin-right: 8px;
            }
            .text {
              font-size: 14px;
              color: white;
              vertical-align: middle;
            }
          }
        }
      }
    }
    .right {
      width: 480px;
      margin-left: 80px;
      padding-top: 10px;
      .login-main-content {
        position: relative;
        width: 100%;
        height: 500px;
        // height: 510px;
        background-color: white;
        border-radius: 6px;
        overflow: hidden;
        .logo-box {
          position: relative;
          width: 100%;
          font-weight: bold;
          font-size: 20px;
          color: #4c4c4c;
          letter-spacing: 2px;
          padding: 0 40px;
          margin: 15px 0 20px;
          &:before {
            position: absolute;
            top: 50%;
            left: 24px;
            transform: translateY(-50%);
            content: '';
            width: 4px;
            height: 16px;
            background-color: #3e6bea;
            border-radius: 2px;
            display: block;
          }
        }
        .use-tip {
          position: absolute;
          left: 0;
          bottom: 18px;
          width: 100%;
          text-align: center;
          color: #999;
          font-size: 12px;
          div + div {
            margin-top: 3px;
          }
          .text {
            vertical-align: middle;
          }
          .icon {
            width: 15px;
            display: inline-block;
            vertical-align: middle;
          }
        }
      }

      // @media screen and (max-width: 1550px) {
        // width: 480px;
        // margin-left: 80px;
        // padding-top: 10px;
        // .login-main-content {
          // height: 450px;
          // .logo-box {
            // font-size: 20px;
            // padding: 0 40px;
            // margin: 15px 0 20px;
            // &:before {
            //   height: 16px;
            //   left: 24px;
            // }
          // }
          // .use-tip {
          //   font-size: 12px;
          //   .icon {
          //     width: 15px;
          //   }
          // }
        // }
      // }
    }

    @media screen and (max-width: 1550px) {
      margin-top: -20px;
    }
  }
}

.download-popover {
  .popover-box {
    width: 126px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    .qrcode {
      width: 126px;
      height: 126px;
    }
    .down-text {
      width: 126px;
      font-size: 12px;
      text-align: center;
      color: #666;
      margin-top: 5px;
    }
  }
}

.create-wrapper {
  .container {
    .left {
      .activity-list {
        width: 700px;
        display: flex;
        flex-wrap: wrap;
        margin-left: 34px;
        margin-top: 26px;
        .activity-list-item {
          width: 350px;
          display: flex;
          align-items: center;
          justify-content: flex-start;
          margin: 15px 0;
          .icon {
            font-size: 26px;
            color: white;
            margin-right: 10px;
            display: flex;
          }
          .box {
            .activity-title {
              font-size: 18px;
              color: white;
              margin-bottom: 5px;
            }
            .text {
              color: white;
              font-size: 14px;
            }
          }
        }
      }
      @media screen and (max-width: 1550px) {
        .main-pic {
          width: 450px;
          margin-bottom: 5px;
        }
        .activity-list {
          width: 500px;
          margin-top: 5px;
          margin-left: 40px;
          .activity-list-item {
            width: 250px;
            margin: 6px 0;
            .icon {
              font-size: 20px;
            }
            .box {
              .activity-title {
                font-size: 16px;
              }
              .text {
                font-size: 12px;
              }
            }
          }
        }
      }
    }
    .right {
      .login-main-content {
        height: 490px;
        // @media screen and (max-width: 1550px) {
        //   height: 490px;
        // }
      }
    }
  }
}
</style>
