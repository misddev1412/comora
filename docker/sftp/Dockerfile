FROM alpine:3.23

ARG ALPINE_MIRROR=https://dl-3.alpinelinux.org/alpine
RUN sed -i "s|https://dl-cdn.alpinelinux.org/alpine|$ALPINE_MIRROR|g" /etc/apk/repositories \
    && apk add --no-cache openssh-server shadow \
    && addgroup sftp
COPY sshd_config /etc/ssh/sshd_config
COPY entrypoint.sh /entrypoint.sh
EXPOSE 22
CMD ["sh", "/entrypoint.sh"]
