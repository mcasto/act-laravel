import callApi from "src/assets/call-api";
import { useStore } from "../store";

export default (model) => {
  const store = useStore();

  callApi({
    path: "/create-user",
    method: "post",
    payload: model.user,
    useAuth: true,
  }).then((response) => {
    // Rejected (callApi already showed why): keep the dialog open so the
    // entries can be corrected.
    if (!response) return;

    store.getUsers();
    model.visible = false;
  });
};
