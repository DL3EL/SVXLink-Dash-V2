cd $1
echo $(pwd)
echo "sudo git config --global --add safe.directory" $1
sudo git config --global --add safe.directory $1
echo "sudo git pull"
sudo git pull
echo $(pwd)

# Nach dem git pull das separate Update-Skript ausführen (wird frisch von Platte geladen)
if [ -f "$1/git_pull_post.sh" ]; then
    echo "Starte git_pull_post.sh..."
    sudo chmod +x "$1/git_pull_post.sh"
    sudo bash "$1/git_pull_post.sh" "$1"
fi

echo $(pwd)
echo Ende
